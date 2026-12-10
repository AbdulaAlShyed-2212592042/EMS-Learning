<?php

namespace Tests\Feature;

use App\Models\FinanceLedgerTransaction;
use App\Models\Institution;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

final class FinanceLedgerTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'StrongPass1234';

    private Institution $institution;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        [$this->institution, $this->token] = $this->createTenant('Ledger Test School');
    }

    public function test_double_entry_cashbook_daily_monthly_reports_and_csv_export(): void
    {
        $cash = $this->createAccount('cash', 'Front office cash');
        $bank = $this->createAccount('bank', 'Operating bank');
        $income = $this->createAccount('income', 'Tuition income');
        $expense = $this->createAccount('expense', 'Utilities');
        $equity = $this->createAccount('equity', 'Opening equity');

        $this->tenantRequest()
            ->postJson('/api/v1/finance/transactions', [
                'transaction_type' => 'opening_balance',
                'account_public_id' => $cash,
                'counterpart_account_public_id' => $equity,
                'amount_minor' => 10000,
                'occurred_on' => '2026-01-01',
                'reference' => 'OPEN-1',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 1);
        $incomeEntry = $this->tenantRequest()
            ->postJson('/api/v1/finance/transactions', [
                'transaction_type' => 'income',
                'account_public_id' => $cash,
                'counterpart_account_public_id' => $income,
                'amount_minor' => 5000,
                'occurred_on' => '2026-01-03',
                'reference' => '=SUM(1,2)',
                'description' => 'Tuition collection',
            ])
            ->assertCreated()
            ->json('data');
        $this->tenantRequest()
            ->postJson('/api/v1/finance/transactions', [
                'transaction_type' => 'expense',
                'account_public_id' => $cash,
                'counterpart_account_public_id' => $expense,
                'amount_minor' => 1200,
                'occurred_on' => '2026-01-03',
                'reference' => 'EXP-1',
            ])
            ->assertCreated();
        $this->tenantRequest()
            ->postJson('/api/v1/finance/transfers', [
                'from_account_public_id' => $cash,
                'to_account_public_id' => $bank,
                'amount_minor' => 20000,
                'occurred_on' => '2026-01-04',
            ])
            ->assertUnprocessable();
        $this->assertDatabaseCount('finance_ledger_transactions', 3);
        $this->tenantRequest()
            ->postJson('/api/v1/finance/transfers', [
                'from_account_public_id' => $cash,
                'to_account_public_id' => $bank,
                'amount_minor' => 2000,
                'occurred_on' => '2026-01-04',
                'reference' => 'MOVE-1',
            ])
            ->assertCreated();

        $accounts = collect($this->tenantRequest()->getJson('/api/v1/finance/accounts')->assertOk()->json('data'))
            ->keyBy('public_id');
        $this->assertSame(11800, $accounts[$cash]['balance_minor']);
        $this->assertSame(2000, $accounts[$bank]['balance_minor']);

        $this->tenantRequest()
            ->getJson('/api/v1/finance/cashbook?account_public_id='.$cash.'&from_date=2026-01-01&to_date=2026-01-31')
            ->assertOk()
            ->assertJsonPath('data.3.running_balance_minor', 11800)
            ->assertJsonPath('closing_balances.'.$cash, 11800);

        $this->tenantRequest()
            ->getJson('/api/v1/finance/ledger-reports?from_date=2026-01-01&to_date=2026-01-31&group_by=daily')
            ->assertOk()
            ->assertJsonPath('data.1.period', '2026-01-03')
            ->assertJsonPath('data.1.income_minor', 5000)
            ->assertJsonPath('data.1.expense_minor', 1200);
        $this->tenantRequest()
            ->getJson('/api/v1/finance/ledger-reports?from_date=2026-01-01&to_date=2026-01-31&group_by=monthly')
            ->assertOk()
            ->assertJsonPath('data.0.period', '2026-01')
            ->assertJsonPath('data.0.net_minor', 3800);

        $export = $this->tenantRequest()
            ->get('/api/v1/finance/ledger-export.csv?from_date=2026-01-01&to_date=2026-01-31')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString("'=SUM(1,2)", $export->streamedContent());

        $this->assertDatabaseHas('finance_ledger_postings', [
            'transaction_id' => $incomeEntry['id'],
            'debit_minor' => 5000,
            'credit_minor' => 0,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'institution_id' => $this->institution->id,
            'action' => 'finance.ledger.transaction.posted',
            'subject_id' => (string) $incomeEntry['id'],
        ]);
    }

    public function test_cross_tenant_accounts_are_isolated_and_posted_entries_are_reversed_not_mutated(): void
    {
        $cash = $this->createAccount('cash', 'Tenant one cash');
        $income = $this->createAccount('income', 'Tenant one income');
        $transaction = $this->tenantRequest()
            ->postJson('/api/v1/finance/transactions', [
                'transaction_type' => 'income',
                'account_public_id' => $cash,
                'counterpart_account_public_id' => $income,
                'amount_minor' => 3000,
                'occurred_on' => '2026-02-01',
                'reference' => 'IN-3',
            ])
            ->assertCreated()
            ->json('data');

        [$otherInstitution, $otherToken] = $this->createTenant('Other Ledger School');
        $otherCash = $this->requestAs($otherToken, $otherInstitution)
            ->postJson('/api/v1/finance/accounts', ['account_type' => 'cash', 'name' => 'Tenant two cash'])
            ->assertCreated()
            ->json('data.public_id');
        $this->requestAs($otherToken, $otherInstitution)
            ->getJson('/api/v1/finance/accounts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $otherCash);
        $this->requestAs($otherToken, $otherInstitution)
            ->postJson('/api/v1/finance/transfers', [
                'from_account_public_id' => $cash,
                'to_account_public_id' => $otherCash,
                'amount_minor' => 100,
                'occurred_on' => '2026-02-02',
            ])
            ->assertNotFound();
        $this->requestAs($otherToken, $otherInstitution)
            ->postJson('/api/v1/finance/transactions', [
                'transaction_type' => 'income',
                'account_public_id' => $cash,
                'counterpart_account_public_id' => $income,
                'amount_minor' => 100,
                'occurred_on' => '2026-02-02',
            ])
            ->assertNotFound();
        $this->assertDatabaseCount('finance_ledger_transactions', 1);

        $reversal = $this->tenantRequest()
            ->postJson("/api/v1/finance/transactions/{$transaction['public_id']}/reverse", [
                'reason' => 'Incorrect amount',
            ])
            ->assertCreated()
            ->assertJsonPath('data.transaction_type', 'reversal')
            ->json('data');
        $this->tenantRequest()
            ->postJson("/api/v1/finance/transactions/{$transaction['public_id']}/reverse", [
                'reason' => 'Duplicate reversal',
            ])
            ->assertConflict();
        $this->assertSame(0, $this->accountBalance($cash));
        $this->assertDatabaseHas('finance_ledger_transactions', [
            'public_id' => $reversal['public_id'],
            'reversal_of_transaction_id' => $transaction['id'],
            'status' => 1,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'institution_id' => $this->institution->id,
            'action' => 'finance.ledger.transaction.reversed',
            'subject_id' => (string) $reversal['id'],
        ]);
        $report = $this->tenantRequest()
            ->getJson('/api/v1/finance/ledger-reports?group_by=daily')
            ->assertOk()
            ->json('data');
        $this->assertSame(0, array_sum(array_column($report, 'income_minor')));

        $posted = FinanceLedgerTransaction::query()->findOrFail($transaction['id']);
        try {
            $posted->forceFill(['reference' => 'changed'])->save();
            $this->fail('Posted finance transactions must not be editable.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }
        try {
            \Illuminate\Support\Facades\DB::transaction(
                static fn () => \Illuminate\Support\Facades\DB::table('finance_ledger_transactions')
                    ->where('id', $transaction['id'])
                    ->delete(),
            );
            $this->fail('The database must not delete posted finance transactions.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', strtolower($exception->getMessage()));
        }
        $this->assertDatabaseHas('finance_ledger_transactions', [
            'id' => $transaction['id'],
            'status' => 1,
        ]);
    }

    private function createAccount(string $type, string $name): string
    {
        return $this->tenantRequest()
            ->postJson('/api/v1/finance/accounts', [
                'account_type' => $type,
                'name' => $name,
            ])
            ->assertCreated()
            ->json('data.public_id');
    }

    private function accountBalance(string $publicId): int
    {
        $response = $this->tenantRequest()->getJson('/api/v1/finance/accounts')->assertOk();
        foreach ($response->json('data') as $account) {
            if ($account['public_id'] === $publicId) {
                return (int) $account['balance_minor'];
            }
        }

        return 0;
    }

    private function createTenant(string $name): array
    {
        $email = 'finance-ledger-'.Str::random(8).'@example.test';
        $response = $this->postJson('/api/v1/institutions/register', [
            'institution_name' => $name.' '.Str::random(6),
            'institution_type' => 'school',
            'admin_name' => 'Ledger Administrator',
            'admin_email' => $email,
            'admin_password' => self::PASSWORD,
            'admin_password_confirmation' => self::PASSWORD,
        ])->assertCreated();
        $institution = Institution::query()
            ->where('public_id', $response->json('data.institution.id'))
            ->firstOrFail();
        $institution->update(['status' => 'active']);
        $user = User::query()->where('public_id', $response->json('data.user.id'))->firstOrFail();

        return [$institution, $user->createToken('finance-ledger-test')->plainTextToken];
    }

    private function tenantRequest()
    {
        return $this->requestAs($this->token, $this->institution);
    }

    private function requestAs(string $token, Institution $institution)
    {
        Auth::forgetGuards();

        return $this->withToken($token)->withHeader('X-Institution-ID', $institution->public_id);
    }
}
