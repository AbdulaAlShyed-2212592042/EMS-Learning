<?php

namespace App\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\Institution;
use App\Services\FinanceLedgerService;
use App\Services\FinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class FinanceController
{
    public function accounts(Request $request, FinanceLedgerService $ledger): JsonResponse
    {
        return response()->json(['data' => $ledger->accounts($this->institution($request))]);
    }

    public function storeAccount(Request $request, FinanceLedgerService $ledger): JsonResponse
    {
        $data = $request->validate([
            'account_type' => ['required', Rule::in(['bank', 'cash', 'income', 'expense', 'equity'])],
            'name' => ['required', 'string', 'max:160'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        return response()->json([
            'data' => $ledger->createAccount(
                $this->institution($request),
                $request->user(),
                $data,
                $request,
            ),
        ], 201);
    }

    public function updateAccount(string $account, Request $request, FinanceLedgerService $ledger): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:120'],
            'is_active' => ['sometimes', 'required', 'integer', Rule::in([0, 1])],
        ]);
        if ($data === []) {
            throw ValidationException::withMessages([
                'account' => 'At least one account field must be provided.',
            ]);
        }

        return response()->json([
            'data' => $ledger->updateAccount(
                $this->institution($request),
                $request->user(),
                $account,
                $data,
                $request,
            ),
        ]);
    }

    public function transactions(Request $request, FinanceLedgerService $ledger): JsonResponse
    {
        $filters = $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'account_public_id' => ['nullable', 'string', 'size:26'],
            'transaction_type' => ['nullable', Rule::in(['income', 'expense', 'opening_balance', 'transfer', 'reversal'])],
        ]);

        return response()->json(['data' => $ledger->transactions($this->institution($request), $filters)]);
    }

    public function storeLedgerEntry(Request $request, FinanceLedgerService $ledger): JsonResponse
    {
        $data = $request->validate([
            'transaction_type' => ['required', Rule::in(['income', 'expense', 'opening_balance'])],
            'account_public_id' => ['required', 'string', 'size:26'],
            'counterpart_account_public_id' => ['required', 'string', 'size:26'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'occurred_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json([
            'data' => $ledger->recordEntry(
                $this->institution($request),
                $request->user(),
                $data,
                $request,
            ),
        ], 201);
    }

    public function storeTransfer(Request $request, FinanceLedgerService $ledger): JsonResponse
    {
        $data = $request->validate([
            'from_account_public_id' => ['required', 'string', 'size:26'],
            'to_account_public_id' => ['required', 'string', 'size:26', 'different:from_account_public_id'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'occurred_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json([
            'data' => $ledger->transfer(
                $this->institution($request),
                $request->user(),
                $data,
                $request,
            ),
        ], 201);
    }

    public function reverseLedgerEntry(string $transaction, Request $request, FinanceLedgerService $ledger): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return response()->json([
            'data' => $ledger->reverse(
                $this->institution($request),
                $request->user(),
                $transaction,
                $data['reason'],
                $request,
            ),
        ], 201);
    }

    public function cashbook(Request $request, FinanceLedgerService $ledger): JsonResponse
    {
        $filters = $request->validate([
            'account_public_id' => ['required', 'string', 'size:26'],
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
        ]);

        return response()->json($ledger->cashbook($this->institution($request), $filters));
    }

    public function ledgerReports(Request $request, FinanceLedgerService $ledger): JsonResponse
    {
        $filters = $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'group_by' => ['nullable', Rule::in(['daily', 'monthly'])],
        ]);

        return response()->json(['data' => $ledger->report($this->institution($request), $filters)]);
    }

    public function exportLedger(Request $request, FinanceLedgerService $ledger): StreamedResponse
    {
        $filters = $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'account_public_id' => ['nullable', 'string', 'size:26'],
        ]);
        $rows = $ledger->exportRows($this->institution($request), $filters);
        $filename = 'finance-ledger-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(static function () use ($rows): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Could not open the finance ledger export stream.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Date',
                'Transaction ID',
                'Type',
                'Reference',
                'Description',
                'Account',
                'Debit (minor)',
                'Credit (minor)',
                'Status',
            ]);
            foreach ($rows as $row) {
                fputcsv($output, array_map(
                    static fn (mixed $value): string => self::csvCell((string) ($value ?? '')),
                    [
                        $row->occurred_on,
                        $row->public_id,
                        $row->transaction_type,
                        $row->reference,
                        $row->description,
                        $row->account_name,
                        $row->debit_minor,
                        $row->credit_minor,
                        'posted',
                    ],
                ));
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function categories(Request $request, FinanceService $finance): JsonResponse
    {
        return response()->json(['data' => $finance->categories($this->institution($request))]);
    }

    public function academicYears(Request $request, FinanceService $finance): JsonResponse
    {
        return response()->json(['data' => $finance->academicYears($this->institution($request))]);
    }

    public function students(Request $request, FinanceService $finance): JsonResponse
    {
        return response()->json(['data' => $finance->students($this->institution($request))]);
    }

    public function classes(Request $request, FinanceService $finance): JsonResponse
    {
        return response()->json(['data' => $finance->classes($this->institution($request))]);
    }

    public function storeCategory(Request $request, FinanceService $finance): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:160',
                Rule::unique('fee_categories', 'name')->where('institution_id', $institution->id),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'frequency' => ['required', Rule::in(['monthly', 'one_off'])],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'due_day' => ['required', 'integer', 'between:1,31'],
            'grace_days' => ['required', 'integer', 'between:0,365'],
            'late_fee_minor' => ['required', 'integer', 'min:0'],
        ]);

        return response()->json([
            'data' => $finance->createCategory($institution, $request->user(), $data, $request),
        ], 201);
    }

    public function updateCategory(string $category, Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'frequency' => ['sometimes', Rule::in(['monthly', 'one_off'])],
            'amount_minor' => ['sometimes', 'integer', 'min:1'],
            'due_day' => ['sometimes', 'integer', 'between:1,31'],
            'grace_days' => ['sometimes', 'integer', 'between:0,365'],
            'late_fee_minor' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if ($data === []) {
            throw ValidationException::withMessages([
                'category' => 'At least one category field must be provided.',
            ]);
        }

        return response()->json([
            'data' => $finance->updateCategory(
                $this->institution($request),
                $request->user(),
                $category,
                $data,
                $request,
            ),
        ]);
    }

    public function assignments(Request $request, FinanceService $finance): JsonResponse
    {
        return response()->json(['data' => $finance->assignments($this->institution($request))]);
    }

    public function storeAssignment(Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate([
            'category_public_id' => ['required', 'string', 'size:26'],
            'academic_year_public_id' => ['nullable', 'string', 'size:26'],
            'student_public_id' => ['nullable', 'string', 'size:26'],
            'class_public_id' => ['nullable', 'string', 'size:26'],
            'amount_minor' => ['nullable', 'integer', 'min:1'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);
        if (isset($data['student_public_id']) === isset($data['class_public_id'])) {
            throw ValidationException::withMessages([
                'student_public_id' => 'Choose exactly one student or class as the assignment target.',
            ]);
        }

        return response()->json([
            'data' => $finance->createAssignment(
                $this->institution($request),
                $request->user(),
                $data,
                $request,
            ),
        ], 201);
    }

    public function storeBulkAssignments(Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate([
            'category_public_id' => ['required', 'string', 'size:26'],
            'academic_year_public_id' => ['nullable', 'string', 'size:26'],
            'student_public_ids' => ['required', 'array', 'min:1', 'max:500'],
            'student_public_ids.*' => ['required', 'string', 'size:26', 'distinct'],
            'amount_minor' => ['nullable', 'integer', 'min:1'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);

        return response()->json([
            'data' => $finance->createBulkAssignments(
                $this->institution($request),
                $request->user(),
                $data,
                $request,
            ),
        ], 201);
    }

    public function generateMonthly(Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m']]);

        return response()->json([
            'data' => $finance->generateMonthly(
                $this->institution($request),
                $request->user(),
                $data['period'],
                $request,
            ),
        ]);
    }

    public function issueOneOff(string $assignment, Request $request, FinanceService $finance): JsonResponse
    {
        return response()->json([
            'data' => $finance->issueOneOff(
                $this->institution($request),
                $request->user(),
                $assignment,
                $request,
            ),
        ]);
    }

    public function invoices(Request $request, FinanceService $finance): JsonResponse
    {
        $filters = $this->reportFilters($request);
        $filters += $request->validate([
            'student' => ['nullable', 'string', 'size:26'],
        ]);

        return response()->json($finance->invoices($this->institution($request), $filters));
    }

    public function myFees(Request $request, FinanceService $finance): JsonResponse
    {
        $membership = $request->attributes->get('currentMembership');
        if ($membership === null || ! $membership->roles()->whereIn('slug', ['student', 'parent'])->exists()) {
            throw new AccessDeniedHttpException('This action is unauthorized.');
        }

        return response()->json([
            'data' => $finance->personalFees($this->institution($request), $request->user()),
        ]);
    }

    public function showInvoice(string $invoice, Request $request, FinanceService $finance): JsonResponse
    {
        return response()->json([
            'data' => $finance->invoiceDetails($this->institution($request), $invoice),
        ]);
    }

    public function reports(Request $request, FinanceService $finance): JsonResponse
    {
        return response()->json([
            'data' => $finance->reports($this->institution($request), $this->reportFilters($request)),
        ]);
    }

    public function exportReport(Request $request, FinanceService $finance): StreamedResponse
    {
        $filters = $this->reportFilters($request);
        $rows = $finance->reportRows($this->institution($request), $filters);
        $filename = 'finance-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(static function () use ($rows): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Could not open the finance export stream.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Invoice number',
                'Student number',
                'Student name',
                'Academic year',
                'Class',
                'Fee category',
                'Billing period',
                'Issued date',
                'Due date',
                'Amount (minor)',
                'Discount (minor)',
                'Late fee (minor)',
                'Settled (minor)',
                'Outstanding (minor)',
                'Status',
            ]);
            foreach ($rows as $row) {
                fputcsv($output, array_map(
                    static fn (mixed $value): string => self::csvCell((string) ($value ?? '')),
                    [
                        $row->invoice_number,
                        $row->student_number,
                        $row->student_name,
                        $row->academic_year_name,
                        $row->class_name,
                        $row->category_name,
                        $row->billing_period,
                        $row->issued_at,
                        $row->due_date,
                        $row->amount_minor,
                        (int) $row->scholarship_discount_minor + (int) $row->manual_discount_minor,
                        $row->late_fee_minor,
                        $row->settled_minor,
                        max(0, (int) $row->total_minor - (int) $row->settled_minor),
                        $row->status,
                    ],
                ));
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function payments(Request $request, FinanceService $finance): JsonResponse
    {
        return response()->json($finance->payments($this->institution($request)));
    }

    public function storePayment(Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate([
            'student_public_id' => ['required', 'string', 'size:26'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::in(['cash', 'bank_transfer', 'other'])],
            'reference' => ['nullable', 'string', 'max:120'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'idempotency_key' => ['required', 'uuid'],
            'invoice_public_ids' => ['sometimes', 'array', 'max:50'],
            'invoice_public_ids.*' => ['string', 'size:26', 'distinct'],
        ]);

        return response()->json([
            'data' => $finance->recordPayment(
                $this->institution($request),
                $request->user(),
                $data,
                $request,
            ),
        ], 201);
    }

    public function verifyPayment(string $payment, Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return response()->json([
            'data' => $finance->decidePayment(
                $this->institution($request),
                $request->user(),
                $payment,
                'verify',
                $data['reason'] ?? null,
                $request,
            ),
        ]);
    }

    public function rejectPayment(string $payment, Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return response()->json([
            'data' => $finance->decidePayment(
                $this->institution($request),
                $request->user(),
                $payment,
                'reject',
                $data['reason'],
                $request,
            ),
        ]);
    }

    public function requestRefund(string $payment, Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        return response()->json([
            'data' => $finance->requestRefund(
                $this->institution($request),
                $request->user(),
                $payment,
                (int) $data['amount_minor'],
                $data['reason'],
                $request,
            ),
        ], 201);
    }

    public function refunds(Request $request, FinanceService $finance): JsonResponse
    {
        return response()->json($finance->refunds($this->institution($request)));
    }

    public function approveRefund(string $refund, Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return response()->json([
            'data' => $finance->decideRefund(
                $this->institution($request),
                $request->user(),
                $refund,
                'approve',
                $data['reason'] ?? null,
                $request,
            ),
        ]);
    }

    public function rejectRefund(string $refund, Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return response()->json([
            'data' => $finance->decideRefund(
                $this->institution($request),
                $request->user(),
                $refund,
                'reject',
                $data['reason'],
                $request,
            ),
        ]);
    }

    public function adjustInvoice(string $invoice, Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['discount', 'waiver', 'late_fee_waiver', 'deadline_extension'])],
            'amount_minor' => ['required_if:type,discount,waiver,late_fee_waiver', 'nullable', 'integer', 'min:1'],
            'new_due_date' => ['required_if:type,deadline_extension', 'nullable', 'date'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        return response()->json([
            'data' => $finance->adjustInvoice(
                $this->institution($request),
                $request->user(),
                $invoice,
                $data,
                $request,
            ),
        ]);
    }

    public function approveAdjustment(string $adjustment, Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return response()->json([
            'data' => $finance->decideAdjustment(
                $this->institution($request),
                $request->user(),
                $adjustment,
                'approve',
                $data['reason'] ?? null,
                $request,
            ),
        ]);
    }

    public function rejectAdjustment(string $adjustment, Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return response()->json([
            'data' => $finance->decideAdjustment(
                $this->institution($request),
                $request->user(),
                $adjustment,
                'reject',
                $data['reason'],
                $request,
            ),
        ]);
    }

    public function receipts(Request $request, FinanceService $finance): JsonResponse
    {
        return response()->json($finance->receipts($this->institution($request)));
    }

    public function showReceipt(string $receipt, Request $request, FinanceService $finance): JsonResponse
    {
        return response()->json([
            'data' => $finance->receiptDetails($this->institution($request), $receipt),
        ]);
    }

    public function receiptPdf(string $receipt, Request $request, FinanceService $finance): Response
    {
        $details = $finance->receiptDetails($this->institution($request), $receipt);

        return Pdf::loadView('finance.receipt', ['receipt' => $details])
            ->setPaper('a4')
            ->setOptions(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false])
            ->download($details['receipt_number'].'.pdf');
    }

    public function cancelReceipt(string $receipt, Request $request, FinanceService $finance): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return response()->json([
            'data' => $finance->cancelReceipt(
                $this->institution($request),
                $request->user(),
                $receipt,
                $data['reason'],
                $request,
            ),
        ]);
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }

    private function reportFilters(Request $request): array
    {
        $filters = $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'academic_year_public_id' => ['nullable', 'string', 'size:26'],
            'class_public_id' => ['nullable', 'string', 'size:26'],
            'status' => ['nullable', Rule::in(['open', 'partial', 'paid', 'overdue', 'void'])],
            'period' => ['nullable', 'date_format:Y-m'],
        ]);

        return $filters;
    }

    private static function csvCell(string $value): string
    {
        return preg_match('/^[\s]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
    }
}
