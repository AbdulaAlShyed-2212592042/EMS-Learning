<?php

namespace App\Services;

use App\Models\FinanceAccount;
use App\Models\FinanceLedgerPosting;
use App\Models\FinanceLedgerTransaction;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class FinanceLedgerService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function accounts(Institution $institution): array
    {
        return DB::table('finance_accounts as a')
            ->leftJoin('finance_ledger_postings as p', function ($join): void {
                $join->on('p.account_id', '=', 'a.id')->on('p.institution_id', '=', 'a.institution_id');
            })
            ->leftJoin('finance_ledger_transactions as t', function ($join): void {
                $join->on('t.id', '=', 'p.transaction_id')
                    ->on('t.institution_id', '=', 'p.institution_id')
                    ->where('t.status', 1);
            })
            ->where('a.institution_id', $institution->id)
            ->groupBy('a.id')
            ->orderBy('a.account_type')
            ->orderBy('a.name')
            ->get([
                'a.public_id',
                'a.account_type',
                'a.name',
                'a.reference',
                'a.currency',
                'a.is_active',
                DB::raw('COALESCE(SUM(CASE WHEN t.id IS NULL THEN 0 ELSE p.debit_minor - p.credit_minor END), 0) AS balance_minor'),
            ])
            ->map(static function (object $account): object {
                $account->is_active = (int) $account->is_active;
                $account->balance_minor = (int) $account->balance_minor;

                return $account;
            })
            ->all();
    }

    public function createAccount(Institution $institution, User $actor, array $data, Request $request): FinanceAccount
    {
        return DB::transaction(function () use ($institution, $actor, $data, $request): FinanceAccount {
            if (FinanceAccount::query()
                ->where('institution_id', $institution->id)
                ->where('name', $data['name'])
                ->exists()) {
                throw new ConflictHttpException('An account with this name already exists.');
            }

            $account = FinanceAccount::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'account_type' => $data['account_type'],
                'name' => $data['name'],
                'reference' => $data['reference'] ?? null,
                'currency' => 'BDT',
                'is_active' => 1,
                'created_by' => $actor->id,
            ]);
            $this->audit->record(
                'finance.account.created',
                $actor,
                $institution,
                $account,
                ['account_type' => $account->account_type],
                $request,
            );

            return $account;
        });
    }

    public function updateAccount(
        Institution $institution,
        User $actor,
        string $accountPublicId,
        array $data,
        Request $request,
    ): FinanceAccount {
        return DB::transaction(function () use ($institution, $actor, $accountPublicId, $data, $request): FinanceAccount {
            $account = FinanceAccount::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $accountPublicId)
                ->lockForUpdate()
                ->firstOrFail();
            if (isset($data['name']) && FinanceAccount::query()
                ->where('institution_id', $institution->id)
                ->where('name', $data['name'])
                ->where('id', '<>', $account->id)
                ->exists()) {
                throw new ConflictHttpException('An account with this name already exists.');
            }

            $account->fill($data)->save();
            $this->audit->record(
                'finance.account.updated',
                $actor,
                $institution,
                $account,
                ['fields' => array_keys($data)],
                $request,
            );

            return $account->refresh();
        });
    }

    public function transactions(Institution $institution, array $filters): array
    {
        return $this->transactionRows($institution, $filters)
            ->orderByDesc('t.occurred_on')
            ->orderByDesc('t.id')
            ->limit(1000)
            ->get()
            ->all();
    }

    public function recordEntry(
        Institution $institution,
        User $actor,
        array $data,
        Request $request,
    ): FinanceLedgerTransaction {
        $type = $data['transaction_type'];
        $cashAccount = $this->findAccount($institution, $data['account_public_id']);
        $counterpartType = match ($type) {
            'income' => 'income',
            'expense' => 'expense',
            'opening_balance' => 'equity',
        };
        $counterpart = $this->findAccount($institution, $data['counterpart_account_public_id']);
        if ($cashAccount->id === $counterpart->id) {
            throw new UnprocessableEntityHttpException('The cash/bank and counterpart accounts must be different.');
        }
        if (! in_array($cashAccount->account_type, ['bank', 'cash'], true)
            || $counterpart->account_type !== $counterpartType) {
            throw new UnprocessableEntityHttpException('The selected accounts do not match this transaction type.');
        }

        $amount = (int) $data['amount_minor'];
        $lines = match ($type) {
            'income', 'opening_balance' => [
                ['account_id' => $cashAccount->id, 'debit_minor' => $amount, 'credit_minor' => 0],
                ['account_id' => $counterpart->id, 'debit_minor' => 0, 'credit_minor' => $amount],
            ],
            'expense' => [
                ['account_id' => $counterpart->id, 'debit_minor' => $amount, 'credit_minor' => 0],
                ['account_id' => $cashAccount->id, 'debit_minor' => 0, 'credit_minor' => $amount],
            ],
        };

        return $this->postTransaction($institution, $actor, $data, $lines, $request);
    }

    public function transfer(
        Institution $institution,
        User $actor,
        array $data,
        Request $request,
    ): FinanceLedgerTransaction {
        return DB::transaction(function () use ($institution, $actor, $data, $request): FinanceLedgerTransaction {
            $source = $this->findAccount($institution, $data['from_account_public_id']);
            $destination = $this->findAccount($institution, $data['to_account_public_id']);
            if ($source->id === $destination->id) {
                throw new UnprocessableEntityHttpException('A transfer must use two different accounts.');
            }
            if (! in_array($source->account_type, ['bank', 'cash'], true)
                || ! in_array($destination->account_type, ['bank', 'cash'], true)) {
                throw new UnprocessableEntityHttpException('Transfers are only allowed between bank and cash accounts.');
            }

            $accounts = [$source, $destination];
            usort($accounts, static fn (FinanceAccount $left, FinanceAccount $right): int => $left->id <=> $right->id);
            foreach ($accounts as $account) {
                FinanceAccount::query()
                    ->where('institution_id', $institution->id)
                    ->whereKey($account->id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }
            $available = $this->accountBalance($institution, $source->id);
            $amount = (int) $data['amount_minor'];
            if ($amount > $available) {
                throw new UnprocessableEntityHttpException('The source account does not have enough available balance.');
            }

            return $this->postTransaction($institution, $actor, $data, [
                ['account_id' => $destination->id, 'debit_minor' => $amount, 'credit_minor' => 0],
                ['account_id' => $source->id, 'debit_minor' => 0, 'credit_minor' => $amount],
            ], $request, 'transfer');
        });
    }

    public function reverse(
        Institution $institution,
        User $actor,
        string $transactionPublicId,
        string $reason,
        Request $request,
    ): FinanceLedgerTransaction {
        return DB::transaction(function () use ($institution, $actor, $transactionPublicId, $reason, $request): FinanceLedgerTransaction {
            $original = FinanceLedgerTransaction::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $transactionPublicId)
                ->lockForUpdate()
                ->firstOrFail();
            if ((int) $original->status !== 1) {
                throw new UnprocessableEntityHttpException('Only posted transactions can be reversed.');
            }
            if ($original->transaction_type === 'reversal') {
                throw new UnprocessableEntityHttpException('A reversal cannot itself be reversed.');
            }
            if (FinanceLedgerTransaction::query()
                ->where('institution_id', $institution->id)
                ->where('reversal_of_transaction_id', $original->id)
                ->exists()) {
                throw new ConflictHttpException('This transaction has already been reversed.');
            }

            $lines = $original->postings()
                ->orderBy('account_id')
                ->get()
                ->map(static fn (FinanceLedgerPosting $line): array => [
                    'account_id' => $line->account_id,
                    'debit_minor' => $line->credit_minor,
                    'credit_minor' => $line->debit_minor,
                ])
                ->all();
            $transaction = $this->postTransaction(
                $institution,
                $actor,
                [
                    'amount_minor' => $original->amount_minor,
                    'occurred_on' => now()->toDateString(),
                    'reference' => $original->reference,
                    'description' => 'Reversal: '.$reason,
                ],
                $lines,
                $request,
                'reversal',
                $original->id,
            );
            $this->audit->record(
                'finance.ledger.transaction.reversed',
                $actor,
                $institution,
                $transaction,
                [
                    'reversal_of_public_id' => $original->public_id,
                    'reason' => $reason,
                    'amount_minor' => $original->amount_minor,
                ],
                $request,
            );

            return $transaction;
        });
    }

    public function cashbook(Institution $institution, array $filters): array
    {
        $account = $filters['account_public_id'] ?? null;
        $accountId = $account === null ? null : $this->findAccount($institution, $account, false)->id;
        if ($accountId !== null && ! in_array(
            FinanceAccount::query()->whereKey($accountId)->value('account_type'),
            ['bank', 'cash'],
            true,
        )) {
            throw new UnprocessableEntityHttpException('Cash books are available only for bank and cash accounts.');
        }
        $rows = $this->transactionRows($institution, $filters, $accountId)
            ->orderBy('t.occurred_on')
            ->orderBy('t.id')
            ->limit(5000)
            ->get();

        $runningBalances = [];
        if ($accountId !== null) {
            $opening = (int) DB::table('finance_ledger_postings as p')
                ->join('finance_ledger_transactions as t', function ($join): void {
                    $join->on('t.id', '=', 'p.transaction_id')
                        ->on('t.institution_id', '=', 'p.institution_id');
                })
                ->where('p.institution_id', $institution->id)
                ->where('p.account_id', $accountId)
                ->where('t.status', 1)
                ->when(isset($filters['from_date']), static fn (Builder $query) => $query->where('t.occurred_on', '<', $filters['from_date']))
                ->when(! isset($filters['from_date']), static fn (Builder $query) => $query->whereRaw('1 = 0'))
                ->selectRaw('COALESCE(SUM(p.debit_minor - p.credit_minor), 0) AS balance')
                ->value('balance');
            $runningBalances[$account] = (int) $opening;
        }

        $data = $rows->map(function (object $row) use (&$runningBalances): object {
            $accountPublicId = $row->account_public_id;
            $runningBalances[$accountPublicId] = ($runningBalances[$accountPublicId] ?? 0) + (int) $row->signed_amount_minor;
            $row->running_balance_minor = $runningBalances[$accountPublicId];

            return $row;
        })->all();

        return [
            'data' => $data,
            'closing_balances' => $runningBalances,
        ];
    }

    public function report(Institution $institution, array $filters): array
    {
        $period = $filters['group_by'] ?? 'daily';
        $periodSql = $period === 'monthly'
            ? "TO_CHAR(DATE_TRUNC('month', t.occurred_on), 'YYYY-MM')"
            : "TO_CHAR(t.occurred_on, 'YYYY-MM-DD')";

        return DB::table('finance_ledger_transactions as t')
            ->leftJoin('finance_ledger_transactions as original', function ($join): void {
                $join->on('original.id', '=', 't.reversal_of_transaction_id')
                    ->on('original.institution_id', '=', 't.institution_id');
            })
            ->where('t.institution_id', $institution->id)
            ->where('t.status', 1)
            ->when(isset($filters['from_date']), static fn (Builder $query) => $query->where('t.occurred_on', '>=', $filters['from_date']))
            ->when(isset($filters['to_date']), static fn (Builder $query) => $query->where('t.occurred_on', '<=', $filters['to_date']))
            ->groupByRaw($periodSql)
            ->orderByRaw($periodSql)
            ->get([
                DB::raw($periodSql.' AS period'),
                DB::raw("COALESCE(SUM(CASE
                    WHEN COALESCE(original.transaction_type, t.transaction_type) = 'income'
                    THEN CASE WHEN t.transaction_type = 'reversal' THEN -t.amount_minor ELSE t.amount_minor END
                    ELSE 0 END), 0) AS income_minor"),
                DB::raw("COALESCE(SUM(CASE
                    WHEN COALESCE(original.transaction_type, t.transaction_type) = 'expense'
                    THEN CASE WHEN t.transaction_type = 'reversal' THEN -t.amount_minor ELSE t.amount_minor END
                    ELSE 0 END), 0) AS expense_minor"),
                DB::raw('COUNT(*) AS transaction_count'),
            ])
            ->map(static function (object $row): object {
                $row->income_minor = (int) $row->income_minor;
                $row->expense_minor = (int) $row->expense_minor;
                $row->transaction_count = (int) $row->transaction_count;
                $row->net_minor = $row->income_minor - $row->expense_minor;

                return $row;
            })
            ->all();
    }

    public function exportRows(Institution $institution, array $filters): array
    {
        return $this->transactionRows($institution, $filters, null, true)
            ->orderBy('t.occurred_on')
            ->orderBy('t.id')
            ->limit(10000)
            ->get()
            ->all();
    }

    private function postTransaction(
        Institution $institution,
        User $actor,
        array $data,
        array $lines,
        Request $request,
        ?string $transactionType = null,
        ?int $reversalOf = null,
    ): FinanceLedgerTransaction {
        return DB::transaction(function () use (
            $institution,
            $actor,
            $data,
            $lines,
            $request,
            $transactionType,
            $reversalOf,
        ): FinanceLedgerTransaction {
            $accountIds = array_values(array_unique(array_column($lines, 'account_id')));
            sort($accountIds);
            $accounts = FinanceAccount::query()
                ->where('institution_id', $institution->id)
                ->whereIn('id', $accountIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($accounts->count() !== count($accountIds)) {
                throw new ModelNotFoundException('One or more accounts do not belong to this institution.');
            }
            foreach ($accounts as $account) {
                if ((int) $account->is_active !== 1 && $transactionType !== 'reversal') {
                    throw new UnprocessableEntityHttpException('Inactive accounts cannot receive new postings.');
                }
            }

            $transaction = FinanceLedgerTransaction::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'transaction_type' => $transactionType ?? $data['transaction_type'],
                'amount_minor' => (int) $data['amount_minor'],
                'currency' => 'BDT',
                'occurred_on' => $data['occurred_on'],
                'reference' => $data['reference'] ?? null,
                'description' => $data['description'] ?? null,
                'status' => 0,
                'reversal_of_transaction_id' => $reversalOf,
                'created_by' => $actor->id,
            ]);
            foreach ($lines as $line) {
                FinanceLedgerPosting::query()->create([
                    'institution_id' => $institution->id,
                    'transaction_id' => $transaction->id,
                    ...$line,
                ]);
            }
            $transaction->forceFill([
                'status' => 1,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ])->save();
            $transaction->load('postings');
            $this->audit->record(
                'finance.ledger.transaction.posted',
                $actor,
                $institution,
                $transaction,
                [
                    'transaction_type' => $transaction->transaction_type,
                    'amount_minor' => $transaction->amount_minor,
                    'reference' => $transaction->reference,
                    'description' => $transaction->description,
                    'accounts' => $transaction->postings->pluck('account_id')->all(),
                    'reversal_of_transaction_id' => $reversalOf,
                ],
                $request,
            );

            return $transaction;
        });
    }

    private function findAccount(Institution $institution, string $publicId, bool $requireActive = true): FinanceAccount
    {
        $account = FinanceAccount::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $publicId)
            ->firstOrFail();
        if ($requireActive && (int) $account->is_active !== 1) {
            throw new UnprocessableEntityHttpException('Inactive accounts cannot receive new postings.');
        }

        return $account;
    }

    private function accountBalance(Institution $institution, int $accountId): int
    {
        return (int) DB::table('finance_ledger_postings as p')
            ->join('finance_ledger_transactions as t', function ($join): void {
                $join->on('t.id', '=', 'p.transaction_id')
                    ->on('t.institution_id', '=', 'p.institution_id');
            })
            ->where('p.institution_id', $institution->id)
            ->where('p.account_id', $accountId)
            ->where('t.status', 1)
            ->selectRaw('COALESCE(SUM(p.debit_minor - p.credit_minor), 0) AS balance')
            ->value('balance');
    }

    private function transactionRows(
        Institution $institution,
        array $filters,
        ?int $accountId = null,
        bool $allowAllAccountTypes = false,
    ): Builder {
        return DB::table('finance_ledger_transactions as t')
            ->join('finance_ledger_postings as p', function ($join): void {
                $join->on('p.transaction_id', '=', 't.id')
                    ->on('p.institution_id', '=', 't.institution_id');
            })
            ->join('finance_accounts as a', function ($join): void {
                $join->on('a.id', '=', 'p.account_id')
                    ->on('a.institution_id', '=', 'p.institution_id');
            })
            ->leftJoin('finance_ledger_transactions as original', function ($join): void {
                $join->on('original.id', '=', 't.reversal_of_transaction_id')
                    ->on('original.institution_id', '=', 't.institution_id');
            })
            ->where('t.institution_id', $institution->id)
            ->where('t.status', 1)
            ->whereIn('a.account_type', $allowAllAccountTypes
                ? ['bank', 'cash', 'income', 'expense', 'equity']
                : ['bank', 'cash'])
            ->when($accountId !== null, static fn (Builder $query) => $query->where('a.id', $accountId))
            ->when(isset($filters['transaction_type']), static fn (Builder $query) => $query->where('t.transaction_type', $filters['transaction_type']))
            ->when(isset($filters['from_date']), static fn (Builder $query) => $query->where('t.occurred_on', '>=', $filters['from_date']))
            ->when(isset($filters['to_date']), static fn (Builder $query) => $query->where('t.occurred_on', '<=', $filters['to_date']))
            ->when(isset($filters['account_public_id']), static fn (Builder $query) => $query->where('a.public_id', $filters['account_public_id']))
            ->select([
                't.public_id',
                't.transaction_type',
                't.amount_minor',
                't.occurred_on',
                't.reference',
                't.description',
                't.status',
                't.posted_at',
                'p.debit_minor',
                'p.credit_minor',
                'a.public_id as account_public_id',
                'a.account_type',
                'a.name as account_name',
                'original.public_id as reversal_of_public_id',
                DB::raw('(p.debit_minor - p.credit_minor) AS signed_amount_minor'),
            ]);
    }
}
