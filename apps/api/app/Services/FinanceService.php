<?php

namespace App\Services;

use App\Models\FeeAssignment;
use App\Models\FeeCategory;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeReceipt;
use App\Models\FeeRefund;
use App\Models\Institution;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class FinanceService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function categories(Institution $institution): array
    {
        return FeeCategory::query()
            ->where('institution_id', $institution->id)
            ->orderBy('name')
            ->get()
            ->toArray();
    }

    public function students(Institution $institution): array
    {
        return DB::table('students')
            ->where('institution_id', $institution->id)
            ->whereIn('status', ['admitted', 'active'])
            ->orderBy('full_name')
            ->limit(1000)
            ->get(['public_id', 'student_number', 'full_name'])
            ->toArray();
    }

    public function personalFees(Institution $institution, User $actor): array
    {
        $guardianStudentIds = DB::table('student_guardians')
            ->join('guardians', 'guardians.id', '=', 'student_guardians.guardian_id')
            ->where('student_guardians.institution_id', $institution->id)
            ->whereRaw('LOWER(guardians.email) = LOWER(?)', [$actor->email])
            ->pluck('student_guardians.student_id');
        $studentIds = Student::query()
            ->where('institution_id', $institution->id)
            ->where(function ($query) use ($actor, $guardianStudentIds): void {
                $query->whereRaw('LOWER(email) = LOWER(?)', [$actor->email])
                    ->orWhereIn('id', $guardianStudentIds);
            })
            ->pluck('id');

        if ($studentIds->isEmpty()) {
            return [];
        }

        $invoices = DB::table('fee_invoices as i')
            ->join('students as s', function ($join): void {
                $join->on('s.id', '=', 'i.student_id')
                    ->on('s.institution_id', '=', 'i.institution_id');
            })
            ->where('i.institution_id', $institution->id)
            ->whereIn('i.student_id', $studentIds)
            ->orderByDesc('i.issued_at')
            ->limit(100)
            ->get([
                'i.invoice_number',
                'i.category_name',
                'i.billing_period',
                'i.currency',
                'i.total_minor',
                'i.settled_minor',
                'i.due_date',
                'i.status',
                'i.issued_at',
                's.full_name as student_name',
            ])
            ->map(static fn (object $invoice): array => [
                'type' => 'invoice',
                'title' => $invoice->invoice_number,
                'subtitle' => $invoice->category_name.' · '.$invoice->billing_period.' · '.$invoice->student_name,
                'currency' => $invoice->currency,
                'amount_minor' => (int) $invoice->total_minor,
                'balance_minor' => $invoice->status === 'void'
                    ? 0
                    : max(0, (int) $invoice->total_minor - (int) $invoice->settled_minor),
                'date' => $invoice->issued_at,
                'due_date' => $invoice->due_date,
                'status' => $invoice->status,
            ]);
        $receipts = DB::table('fee_receipts as r')
            ->join('fee_payments as p', function ($join): void {
                $join->on('p.id', '=', 'r.fee_payment_id')
                    ->on('p.institution_id', '=', 'r.institution_id');
            })
            ->join('students as s', function ($join): void {
                $join->on('s.id', '=', 'p.student_id')
                    ->on('s.institution_id', '=', 'p.institution_id');
            })
            ->where('r.institution_id', $institution->id)
            ->whereIn('p.student_id', $studentIds)
            ->orderByDesc('r.issued_at')
            ->limit(100)
            ->get([
                'r.receipt_number',
                'r.amount_minor',
                'r.currency',
                'r.status',
                'r.issued_at',
                's.full_name as student_name',
            ])
            ->map(static fn (object $receipt): array => [
                'type' => 'receipt',
                'title' => $receipt->receipt_number,
                'subtitle' => $receipt->currency.' · '.$receipt->student_name,
                'amount_minor' => (int) $receipt->amount_minor,
                'balance_minor' => 0,
                'date' => $receipt->issued_at,
                'status' => $receipt->status,
            ]);

        return $invoices
            ->concat($receipts)
            ->sortByDesc('date')
            ->values()
            ->all();
    }

    public function classes(Institution $institution): array
    {
        return DB::table('academic_classes')
            ->where('institution_id', $institution->id)
            ->where('status', 'active')
            ->orderBy('name')
            ->limit(500)
            ->get(['public_id', 'name'])
            ->toArray();
    }

    public function academicYears(Institution $institution): array
    {
        return DB::table('academic_years')
            ->where('institution_id', $institution->id)
            ->orderByDesc('starts_on')
            ->get(['public_id', 'name', 'status', 'starts_on', 'ends_on'])
            ->toArray();
    }

    public function createCategory(
        Institution $institution,
        User $actor,
        array $data,
        Request $request,
    ): FeeCategory {
        return DB::transaction(function () use ($institution, $actor, $data, $request): FeeCategory {
            $category = FeeCategory::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                ...$data,
                'currency' => 'BDT',
            ]);
            $this->audit->record('finance.fee_category.created', $actor, $institution, $category, [], $request);

            return $category;
        });
    }

    public function updateCategory(
        Institution $institution,
        User $actor,
        string $categoryPublicId,
        array $data,
        Request $request,
    ): FeeCategory {
        return DB::transaction(function () use ($institution, $actor, $categoryPublicId, $data, $request): FeeCategory {
            $category = FeeCategory::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $categoryPublicId)
                ->lockForUpdate()
                ->firstOrFail();
            if (isset($data['name']) && FeeCategory::query()
                ->where('institution_id', $institution->id)
                ->where('name', $data['name'])
                ->where('id', '<>', $category->id)
                ->exists()) {
                throw new ConflictHttpException('A fee category with this name already exists.');
            }

            $category->fill($data)->save();
            $this->audit->record(
                'finance.fee_category.updated',
                $actor,
                $institution,
                $category,
                ['fields' => array_keys($data)],
                $request,
            );

            return $category->refresh();
        });
    }

    public function assignments(Institution $institution): array
    {
        return DB::table('fee_assignments as a')
            ->join('fee_categories as c', function ($join): void {
                $join->on('c.id', '=', 'a.fee_category_id')->on('c.institution_id', '=', 'a.institution_id');
            })
            ->leftJoin('students as s', function ($join): void {
                $join->on('s.id', '=', 'a.student_id')->on('s.institution_id', '=', 'a.institution_id');
            })
            ->leftJoin('academic_classes as cl', function ($join): void {
                $join->on('cl.id', '=', 'a.class_id')->on('cl.institution_id', '=', 'a.institution_id');
            })
            ->leftJoin('academic_years as y', function ($join): void {
                $join->on('y.id', '=', 'a.academic_year_id')->on('y.institution_id', '=', 'a.institution_id');
            })
            ->where('a.institution_id', $institution->id)
            ->orderByDesc('a.created_at')
            ->limit(500)
            ->get([
                'a.public_id',
                'a.status',
                'a.starts_on',
                'a.ends_on',
                'a.amount_minor',
                'y.public_id as academic_year_public_id',
                'y.name as academic_year_name',
                'c.name as category_name',
                'c.frequency',
                's.public_id as student_public_id',
                's.full_name as student_name',
                'cl.public_id as class_public_id',
                'cl.name as class_name',
            ])
            ->toArray();
    }

    public function createAssignment(
        Institution $institution,
        User $actor,
        array $data,
        Request $request,
    ): FeeAssignment {
        return DB::transaction(function () use ($institution, $actor, $data, $request): FeeAssignment {
            $category = FeeCategory::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $data['category_public_id'])
                ->where('is_active', true)
                ->firstOrFail();

            $targetQuery = DB::table('fee_assignments')
                ->where('institution_id', $institution->id)
                ->where('fee_category_id', $category->id)
                ->where('status', 'active')
                ->whereDate('starts_on', '<=', $data['ends_on'] ?? '9999-12-31')
                ->where(function ($query) use ($data): void {
                    $query->whereNull('ends_on')
                        ->orWhereDate('ends_on', '>=', $data['starts_on']);
                });
            if (isset($data['student_public_id'])) {
                $studentId = Student::query()
                    ->where('institution_id', $institution->id)
                    ->where('public_id', $data['student_public_id'])
                    ->firstOrFail()
                    ->id;
                $targetQuery->where('student_id', $studentId);
            } else {
                $classId = DB::table('academic_classes')
                    ->where('institution_id', $institution->id)
                    ->where('public_id', $data['class_public_id'])
                    ->value('id');
                if ($classId === null) {
                    throw (new ModelNotFoundException())->setModel('AcademicClass');
                }
                $targetQuery->where('class_id', $classId);
            }
            $academicYearId = null;
            if (isset($data['academic_year_public_id'])) {
                $academicYear = DB::table('academic_years')
                    ->where('institution_id', $institution->id)
                    ->where('public_id', $data['academic_year_public_id'])
                    ->whereIn('status', ['planned', 'active'])
                    ->first(['id']);
                if ($academicYear === null) {
                    throw (new ModelNotFoundException())->setModel('AcademicYear');
                }
                $academicYearId = (int) $academicYear->id;
                $targetQuery->where('academic_year_id', $academicYearId);
            } else {
                $targetQuery->whereNull('academic_year_id');
            }
            if ($targetQuery->exists()) {
                throw new ConflictHttpException('An active overlapping assignment already exists for this fee target.');
            }

            $assignment = new FeeAssignment([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'fee_category_id' => $category->id,
                'academic_year_id' => $academicYearId,
                'student_id' => null,
                'class_id' => null,
                'amount_minor' => $data['amount_minor'] ?? null,
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'] ?? null,
                'status' => 'active',
                'created_by' => $actor->id,
            ]);

            if (isset($data['student_public_id'])) {
                $assignment->student_id = $studentId;
            } else {
                $assignment->class_id = $classId;
            }

            $assignment->save();
            $this->audit->record('finance.fee_assignment.created', $actor, $institution, $assignment, [], $request);

            return $assignment;
        });
    }

    public function createBulkAssignments(
        Institution $institution,
        User $actor,
        array $data,
        Request $request,
    ): array {
        return DB::transaction(function () use ($institution, $actor, $data, $request): array {
            $created = [];
            foreach ($data['student_public_ids'] as $studentPublicId) {
                $created[] = $this->createAssignment(
                    $institution,
                    $actor,
                    [
                        'category_public_id' => $data['category_public_id'],
                        'academic_year_public_id' => $data['academic_year_public_id'] ?? null,
                        'student_public_id' => $studentPublicId,
                        'amount_minor' => $data['amount_minor'] ?? null,
                        'starts_on' => $data['starts_on'],
                        'ends_on' => $data['ends_on'] ?? null,
                    ],
                    $request,
                )->public_id;
            }

            $this->audit->record(
                'finance.fee_assignments.bulk_created',
                $actor,
                $institution,
                $institution,
                ['created' => count($created)],
                $request,
            );

            return ['created' => count($created), 'assignment_public_ids' => $created];
        });
    }

    public function generateMonthly(
        Institution $institution,
        ?User $actor,
        string $period,
        Request $request,
    ): array {
        $month = CarbonImmutable::createFromFormat('!Y-m', $period);
        if ($month === false || $month->format('Y-m') !== $period) {
            throw new UnprocessableEntityHttpException('Billing period must use YYYY-MM format.');
        }

        return DB::transaction(function () use ($institution, $actor, $month, $request): array {
            $created = 0;
            $existing = 0;
            $affected = [];
            $periodStart = $month->startOfMonth();
            $periodEnd = $month->endOfMonth();
            $assignments = FeeAssignment::query()
                ->where('institution_id', $institution->id)
                ->where('status', 'active')
                ->whereDate('starts_on', '<=', $periodEnd)
                ->where(function ($query) use ($periodStart): void {
                    $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $periodStart);
                })
                ->with('category')
                ->get();

            foreach ($assignments as $assignment) {
                if (! $assignment->category->is_active || $assignment->category->frequency !== 'monthly') {
                    continue;
                }
                foreach ($this->assignmentStudents($institution, $assignment, $periodStart, $periodEnd) as $target) {
                    $invoice = $this->issueInvoice(
                        $institution,
                        $assignment,
                        $target['student_id'],
                        $target['academic_session_id'],
                        $target['academic_year_id'],
                        $target['class_id'],
                        $target['section_id'],
                        $periodStart,
                        $month->format('Y-m'),
                    );
                    if ($invoice->wasRecentlyCreated) {
                        $created++;
                        $this->audit->record(
                            'finance.invoice.issued',
                            $actor,
                            $institution,
                            $invoice,
                            ['billing_period' => $month->format('Y-m')],
                            $request,
                        );
                    } else {
                        $existing++;
                    }
                    $affected[$target['student_id'].':'.$target['academic_session_id']] = [
                        'student_id' => $target['student_id'],
                        'session_id' => $target['academic_session_id'],
                    ];
                }
            }
            foreach ($affected as $pair) {
                $this->applyScholarshipsAndCredit(
                    $institution,
                    $pair['student_id'],
                    $pair['session_id'],
                    $actor,
                );
            }

            $this->audit->record(
                'finance.monthly_invoices.generated',
                $actor,
                $institution,
                $institution,
                ['period' => $month->format('Y-m'), 'created' => $created, 'existing' => $existing],
                $request,
            );

            return ['period' => $month->format('Y-m'), 'created' => $created, 'existing' => $existing];
        });
    }

    public function issueOneOff(
        Institution $institution,
        User $actor,
        string $assignmentPublicId,
        Request $request,
    ): array {
        return DB::transaction(function () use ($institution, $actor, $assignmentPublicId, $request): array {
            $assignment = FeeAssignment::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $assignmentPublicId)
                ->where('status', 'active')
                ->with('category')
                ->firstOrFail();
            if ($assignment->category->frequency !== 'one_off') {
                throw new UnprocessableEntityHttpException('Only one-off assignments can be issued this way.');
            }
            if (! $assignment->category->is_active) {
                throw new UnprocessableEntityHttpException('Inactive fee categories cannot issue invoices.');
            }

            $startsOn = CarbonImmutable::parse($assignment->starts_on);
            $created = 0;
            $existing = 0;
            $affected = [];
            foreach ($this->assignmentStudents(
                $institution,
                $assignment,
                $startsOn->startOfMonth(),
                $startsOn->endOfMonth(),
            ) as $target) {
                $invoice = $this->issueInvoice(
                    $institution,
                    $assignment,
                    $target['student_id'],
                    $target['academic_session_id'],
                    $target['academic_year_id'],
                    $target['class_id'],
                    $target['section_id'],
                    $startsOn,
                    'once-'.$assignment->public_id,
                );
                if ($invoice->wasRecentlyCreated) {
                    $created++;
                    $this->audit->record('finance.invoice.issued', $actor, $institution, $invoice, [], $request);
                } else {
                    $existing++;
                }
                $affected[$target['student_id'].':'.$target['academic_session_id']] = [
                    'student_id' => $target['student_id'],
                    'session_id' => $target['academic_session_id'],
                ];
            }
            foreach ($affected as $pair) {
                $this->applyScholarshipsAndCredit(
                    $institution,
                    $pair['student_id'],
                    $pair['session_id'],
                    $actor,
                );
            }

            return ['created' => $created, 'existing' => $existing];
        });
    }

    public function invoices(Institution $institution, array $filters): LengthAwarePaginator
    {
        return DB::table('fee_invoices as i')
            ->join('students as s', function ($join): void {
                $join->on('s.id', '=', 'i.student_id')->on('s.institution_id', '=', 'i.institution_id');
            })
            ->leftJoin('academic_years as y', function ($join): void {
                $join->on('y.id', '=', 'i.academic_year_id')->on('y.institution_id', '=', 'i.institution_id');
            })
            ->leftJoin('academic_classes as cl', function ($join): void {
                $join->on('cl.id', '=', 'i.class_id')->on('cl.institution_id', '=', 'i.institution_id');
            })
            ->where('i.institution_id', $institution->id)
            ->when(isset($filters['status']), fn ($query) => $query->where('i.status', $filters['status']))
            ->when(isset($filters['student']), fn ($query) => $query->where('s.public_id', $filters['student']))
            ->when(isset($filters['period']), fn ($query) => $query->where('i.billing_period', $filters['period']))
            ->when(isset($filters['from_date']), fn ($query) => $query->whereDate('i.issued_at', '>=', $filters['from_date']))
            ->when(isset($filters['to_date']), fn ($query) => $query->whereDate('i.issued_at', '<=', $filters['to_date']))
            ->when(isset($filters['academic_year_public_id']), fn ($query) => $query->where('y.public_id', $filters['academic_year_public_id']))
            ->when(isset($filters['class_public_id']), fn ($query) => $query->where('cl.public_id', $filters['class_public_id']))
            ->orderByDesc('i.issued_at')
            ->paginate(25, [
                'i.public_id',
                'i.invoice_number',
                'i.category_name',
                'i.billing_period',
                'i.amount_minor',
                'i.scholarship_discount_minor',
                'i.manual_discount_minor',
                'i.late_fee_minor',
                'i.total_minor',
                'i.settled_minor',
                'i.due_date',
                'i.status',
                'y.public_id as academic_year_public_id',
                'y.name as academic_year_name',
                'cl.public_id as class_public_id',
                'cl.name as class_name',
                's.public_id as student_public_id',
                's.student_number',
                's.full_name as student_name',
            ]);
    }

    public function invoiceDetails(Institution $institution, string $invoicePublicId): array
    {
        $invoice = FeeInvoice::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $invoicePublicId)
            ->firstOrFail();

        return [
            'invoice' => $invoice,
            'scholarships' => DB::table('fee_scholarship_allocations as a')
                ->join('student_scholarships as s', function ($join): void {
                    $join->on('s.id', '=', 'a.student_scholarship_id')->on('s.institution_id', '=', 'a.institution_id');
                })
                ->where('a.institution_id', $institution->id)
                ->where('a.fee_invoice_id', $invoice->id)
                ->get(['s.public_id', 's.name', 'a.amount_minor']),
            'allocations' => DB::table('fee_payment_allocations as a')
                ->join('fee_payments as p', function ($join): void {
                    $join->on('p.id', '=', 'a.fee_payment_id')->on('p.institution_id', '=', 'a.institution_id');
                })
                ->where('a.institution_id', $institution->id)
                ->where('a.fee_invoice_id', $invoice->id)
                ->orderBy('a.id')
                ->get([
                    'a.allocation_type',
                    'a.amount_minor',
                    'a.created_at',
                    'p.public_id as payment_public_id',
                    'p.status as payment_status',
                    'p.payment_date',
                ]),
            'adjustments' => DB::table('fee_invoice_adjustments')
                ->where('institution_id', $institution->id)
                ->where('fee_invoice_id', $invoice->id)
                ->orderBy('created_at')
                ->get([
                    'public_id',
                    'adjustment_type',
                    'amount_minor',
                    'previous_due_date',
                    'new_due_date',
                    'reason',
                        'status',
                        'created_by',
                        'decided_by',
                        'decided_at',
                        'decision_reason',
                    'created_at',
                ]),
        ];
    }

    public function reports(Institution $institution, array $filters = []): array
    {
        $filteredInvoices = $this->filteredInvoiceQuery($institution, $filters)
            ->where('i.status', '<>', 'void');
        $totals = (clone $filteredInvoices)
            ->selectRaw('COUNT(*) AS invoice_count, COALESCE(SUM(total_minor), 0) AS billed_minor')
            ->selectRaw('COALESCE(SUM(settled_minor), 0) AS settled_minor')
            ->selectRaw('COALESCE(SUM(total_minor - settled_minor), 0) AS outstanding_minor')
            ->first();

        $today = CarbonImmutable::today();
        $monthStart = $today->startOfMonth();
        $yearStart = $today->startOfYear();

        return [
            'invoice_count' => (int) $totals->invoice_count,
            'billed_minor' => (int) $totals->billed_minor,
            'settled_minor' => (int) $totals->settled_minor,
            'outstanding_minor' => (int) $totals->outstanding_minor,
            'collections' => [
                'today_minor' => $this->netCollections($institution, $today, $today),
                'month_minor' => $this->netCollections($institution, $monthStart, $today),
                'year_minor' => $this->netCollections($institution, $yearStart, $today),
            ],
            'overdue' => (clone $filteredInvoices)
                ->where('i.status', 'overdue')
                ->count(),
            'pending_payments' => DB::table('fee_payments')
                ->where('institution_id', $institution->id)
                ->where('status', 'pending')
                ->count(),
            'pending_refunds' => DB::table('fee_refunds')
                ->where('institution_id', $institution->id)
                ->where('status', 'pending')
                ->count(),
        ];
    }

    public function reportRows(Institution $institution, array $filters = []): iterable
    {
        return $this->filteredInvoiceQuery($institution, $filters)
            ->join('students as s', function ($join): void {
                $join->on('s.id', '=', 'i.student_id')->on('s.institution_id', '=', 'i.institution_id');
            })
            ->where('i.status', '<>', 'void')
            ->orderByDesc('i.issued_at')
            ->select([
                'i.invoice_number',
                's.student_number',
                's.full_name as student_name',
                'y.name as academic_year_name',
                'cl.name as class_name',
                'i.category_name',
                'i.billing_period',
                'i.issued_at',
                'i.due_date',
                'i.amount_minor',
                'i.scholarship_discount_minor',
                'i.manual_discount_minor',
                'i.late_fee_minor',
                'i.total_minor',
                'i.settled_minor',
                'i.status',
            ])
            ->cursor();
    }

    public function payments(Institution $institution): LengthAwarePaginator
    {
        return DB::table('fee_payments as p')
            ->join('students as s', function ($join): void {
                $join->on('s.id', '=', 'p.student_id')->on('s.institution_id', '=', 'p.institution_id');
            })
            ->where('p.institution_id', $institution->id)
            ->orderByDesc('p.created_at')
            ->paginate(25, [
                'p.public_id',
                'p.amount_minor',
                'p.method',
                'p.reference',
                'p.payment_date',
                'p.status',
                'p.reason',
                'p.refunded_minor',
                'p.created_at',
                's.public_id as student_public_id',
                's.student_number',
                's.full_name as student_name',
            ]);
    }

    public function receipts(Institution $institution): LengthAwarePaginator
    {
        $receipts = DB::table('fee_receipts as r')
            ->join('fee_payments as p', function ($join): void {
                $join->on('p.id', '=', 'r.fee_payment_id')->on('p.institution_id', '=', 'r.institution_id');
            })
            ->join('students as s', function ($join): void {
                $join->on('s.id', '=', 'p.student_id')->on('s.institution_id', '=', 'p.institution_id');
            })
            ->where('r.institution_id', $institution->id)
            ->orderByDesc('r.issued_at')
            ->paginate(25, [
                'r.public_id',
                'r.receipt_number',
                'r.amount_minor',
                'r.currency',
                'r.status',
                'r.snapshot',
                'r.issued_at',
                's.student_number',
                's.full_name as student_name',
            ]);
        $receipts->getCollection()->transform(static function (object $receipt): object {
            if (is_string($receipt->snapshot)) {
                $receipt->snapshot = json_decode($receipt->snapshot, true, 512, JSON_THROW_ON_ERROR);
            }

            return $receipt;
        });

        return $receipts;
    }

    public function refunds(Institution $institution): LengthAwarePaginator
    {
        return DB::table('fee_refunds as r')
            ->join('fee_payments as p', function ($join): void {
                $join->on('p.id', '=', 'r.fee_payment_id')->on('p.institution_id', '=', 'r.institution_id');
            })
            ->join('students as s', function ($join): void {
                $join->on('s.id', '=', 'p.student_id')->on('s.institution_id', '=', 'p.institution_id');
            })
            ->where('r.institution_id', $institution->id)
            ->orderByDesc('r.created_at')
            ->paginate(25, [
                'r.public_id',
                'r.amount_minor',
                'r.status',
                'r.reason',
                'r.decision_reason',
                'r.created_at',
                'p.public_id as payment_public_id',
                's.student_number',
                's.full_name as student_name',
            ]);
    }

    public function recordPayment(
        Institution $institution,
        User $actor,
        array $data,
        Request $request,
    ): FeePayment {
        return DB::transaction(function () use ($institution, $actor, $data, $request): FeePayment {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ['finance-payment:'.$institution->id.':'.$data['idempotency_key']],
            );
            $invoicePublicIds = array_values(array_unique($data['invoice_public_ids'] ?? []));
            sort($invoicePublicIds);
            $hashData = [
                'student_public_id' => $data['student_public_id'],
                'amount_minor' => (int) $data['amount_minor'],
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'payment_date' => $data['payment_date'],
                'invoice_public_ids' => $invoicePublicIds,
            ];
            $requestHash = hash('sha256', json_encode($hashData, JSON_THROW_ON_ERROR));
            $existing = FeePayment::query()
                ->where('institution_id', $institution->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();
            if ($existing !== null) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    throw new ConflictHttpException('This idempotency key was already used for a different payment.');
                }

                return $existing;
            }

            $student = Student::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $data['student_public_id'])
                ->firstOrFail();
            $payment = FeePayment::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'student_id' => $student->id,
                'amount_minor' => $data['amount_minor'],
                'currency' => 'BDT',
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'idempotency_key' => $data['idempotency_key'],
                'request_hash' => $requestHash,
                'payment_date' => $data['payment_date'],
                'status' => 'pending',
                'recorded_by' => $actor->id,
            ]);

            if ($invoicePublicIds !== []) {
                $invoices = FeeInvoice::query()
                    ->where('institution_id', $institution->id)
                    ->where('student_id', $student->id)
                    ->whereIn('public_id', $invoicePublicIds)
                    ->whereNotIn('status', ['void'])
                    ->get(['id', 'public_id']);
                if ($invoices->count() !== count($invoicePublicIds)) {
                    throw (new ModelNotFoundException())->setModel(FeeInvoice::class);
                }
                foreach ($invoicePublicIds as $position => $publicId) {
                    $invoice = $invoices->firstWhere('public_id', $publicId);
                    DB::table('fee_payment_targets')->insert([
                        'institution_id' => $institution->id,
                        'fee_payment_id' => $payment->id,
                        'fee_invoice_id' => $invoice->id,
                        'position' => $position,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $this->audit->record(
                'finance.payment.submitted',
                $actor,
                $institution,
                $payment,
                ['amount_minor' => $payment->amount_minor],
                $request,
            );

            return $payment;
        });
    }

    public function decidePayment(
        Institution $institution,
        User $actor,
        string $paymentPublicId,
        string $decision,
        ?string $reason,
        Request $request,
    ): FeePayment {
        return DB::transaction(function () use (
            $institution,
            $actor,
            $paymentPublicId,
            $decision,
            $reason,
            $request,
        ): FeePayment {
            $payment = FeePayment::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $paymentPublicId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($payment->status !== 'pending') {
                throw new ConflictHttpException('Only pending payments can be verified or rejected.');
            }
            if ((int) $payment->recorded_by === (int) $actor->id) {
                throw new UnprocessableEntityHttpException('A different authorized user must verify this payment.');
            }

            if ($decision === 'reject') {
                $payment->forceFill([
                    'status' => 'rejected',
                    'reason' => $reason,
                    'verified_by' => $actor->id,
                    'verified_at' => now(),
                ])->save();
                $this->audit->record('finance.payment.rejected', $actor, $institution, $payment, [], $request);

                return $payment;
            }

            $targets = DB::table('fee_payment_targets')
                ->where('institution_id', $institution->id)
                ->where('fee_payment_id', $payment->id)
                ->orderBy('position')
                ->pluck('fee_invoice_id')
                ->all();
            $invoices = FeeInvoice::query()
                ->where('institution_id', $institution->id)
                ->where('student_id', $payment->student_id)
                ->whereNotIn('status', ['void'])
                ->whereRaw('total_minor > settled_minor')
                ->orderBy('due_date')
                ->orderBy('issued_at')
                ->lockForUpdate()
                ->get();
            $byId = $invoices->keyBy('id');
            $ordered = collect($targets)
                ->map(fn ($id) => $byId->get($id))
                ->filter()
                ->concat($invoices->reject(fn (FeeInvoice $invoice): bool => in_array($invoice->id, $targets, true)))
                ->unique('id');
            $remaining = (int) $payment->amount_minor;
            foreach ($ordered as $invoice) {
                if ($remaining <= 0) {
                    break;
                }
                $balance = max(0, (int) $invoice->total_minor - (int) $invoice->settled_minor);
                if ($balance === 0) {
                    continue;
                }
                $amount = min($remaining, $balance);
                DB::table('fee_payment_allocations')->insert([
                    'institution_id' => $institution->id,
                    'fee_payment_id' => $payment->id,
                    'fee_invoice_id' => $invoice->id,
                    'allocation_type' => 'payment',
                    'amount_minor' => $amount,
                    'created_by' => $actor->id,
                    'created_at' => now(),
                ]);
                $this->refreshInvoice($invoice);
                $remaining -= $amount;
            }
            if ($remaining > 0) {
                DB::table('fee_student_credit_ledger')->insert([
                    'institution_id' => $institution->id,
                    'student_id' => $payment->student_id,
                    'fee_payment_id' => $payment->id,
                    'entry_type' => 'surplus',
                    'amount_minor' => $remaining,
                    'created_by' => $actor->id,
                    'created_at' => now(),
                ]);
            }

            $payment->forceFill([
                'status' => 'verified',
                'verified_by' => $actor->id,
                'verified_at' => now(),
            ])->save();
            $student = Student::query()->whereKey($payment->student_id)->firstOrFail();
            $receiptAllocations = DB::table('fee_payment_allocations as a')
                ->join('fee_invoices as i', function ($join): void {
                    $join->on('i.id', '=', 'a.fee_invoice_id')->on('i.institution_id', '=', 'a.institution_id');
                })
                ->leftJoin('academic_years as y', function ($join): void {
                    $join->on('y.id', '=', 'i.academic_year_id')->on('y.institution_id', '=', 'i.institution_id');
                })
                ->leftJoin('academic_classes as cl', function ($join): void {
                    $join->on('cl.id', '=', 'i.class_id')->on('cl.institution_id', '=', 'i.institution_id');
                })
                ->leftJoin('academic_sections as sec', function ($join): void {
                    $join->on('sec.id', '=', 'i.section_id')->on('sec.institution_id', '=', 'i.institution_id');
                })
                ->where('a.institution_id', $institution->id)
                ->where('a.fee_payment_id', $payment->id)
                ->whereIn('a.allocation_type', ['payment', 'credit'])
                ->get([
                    'i.invoice_number',
                    'i.category_name',
                    'a.allocation_type',
                    'a.amount_minor',
                    'y.name as academic_year_name',
                    'cl.name as class_name',
                    'sec.name as section_name',
                ])
                ->map(static fn (object $allocation): array => [
                    'invoice_number' => $allocation->invoice_number,
                    'category_name' => $allocation->category_name,
                    'allocation_type' => $allocation->allocation_type,
                    'amount_minor' => (int) $allocation->amount_minor,
                    'academic_year_name' => $allocation->academic_year_name,
                    'class_name' => $allocation->class_name,
                    'section_name' => $allocation->section_name,
                ])
                ->all();
            $studentCredit = (int) DB::table('fee_student_credit_ledger')
                ->where('institution_id', $institution->id)
                ->where('fee_payment_id', $payment->id)
                ->sum('amount_minor');
            $receipt = FeeReceipt::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'fee_payment_id' => $payment->id,
                'receipt_number' => 'RCP-'.$payment->payment_date->format('Ymd').'-'.Str::upper(Str::random(10)),
                'amount_minor' => $payment->amount_minor,
                'currency' => 'BDT',
                'snapshot' => [
                    'institution_name' => $institution->name,
                    'receipt_title_en' => 'Payment receipt',
                    'receipt_title_bn' => 'পেমেন্ট রসিদ',
                    'institution_email' => $institution->email,
                    'institution_phone' => $institution->phone,
                    'institution_address' => $institution->address,
                    'student_number' => $student->student_number,
                    'student_name' => $student->full_name,
                    'amount_minor' => (int) $payment->amount_minor,
                    'currency' => 'BDT',
                    'payment_method' => $payment->method,
                    'reference' => $payment->reference,
                    'payment_date' => $payment->payment_date->toDateString(),
                    'allocations' => $receiptAllocations,
                    'student_credit_minor' => $studentCredit,
                    'issued_by_name' => $actor->name,
                    'issued_at' => now()->toIso8601String(),
                ],
                'issued_at' => now(),
                'issued_by' => $actor->id,
                'status' => 'issued',
            ]);
            $this->audit->record('finance.payment.verified', $actor, $institution, $payment, [], $request);
            $this->audit->record('finance.receipt.issued', $actor, $institution, $receipt, [], $request);

            return $payment;
        });
    }

    public function requestRefund(
        Institution $institution,
        User $actor,
        string $paymentPublicId,
        int $amountMinor,
        string $reason,
        Request $request,
    ): FeeRefund {
        return DB::transaction(function () use (
            $institution,
            $actor,
            $paymentPublicId,
            $amountMinor,
            $reason,
            $request,
        ): FeeRefund {
            $payment = FeePayment::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $paymentPublicId)
                ->lockForUpdate()
                ->firstOrFail();
            if (! in_array($payment->status, ['verified', 'partially_refunded'], true)) {
                throw new UnprocessableEntityHttpException('Only verified payments may be refunded.');
            }
            $pending = (int) DB::table('fee_refunds')
                ->where('institution_id', $institution->id)
                ->where('fee_payment_id', $payment->id)
                ->where('status', 'pending')
                ->sum('amount_minor');
            if ($amountMinor + $payment->refunded_minor + $pending > $payment->amount_minor) {
                throw new UnprocessableEntityHttpException('Refund amount exceeds the unrefunded payment balance.');
            }

            $refund = FeeRefund::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'fee_payment_id' => $payment->id,
                'amount_minor' => $amountMinor,
                'status' => 'pending',
                'reason' => $reason,
                'requested_by' => $actor->id,
            ]);
            $this->audit->record('finance.refund.requested', $actor, $institution, $refund, [], $request);

            return $refund;
        });
    }

    public function decideRefund(
        Institution $institution,
        User $actor,
        string $refundPublicId,
        string $decision,
        ?string $reason,
        Request $request,
    ): FeeRefund {
        return DB::transaction(function () use (
            $institution,
            $actor,
            $refundPublicId,
            $decision,
            $reason,
            $request,
        ): FeeRefund {
            $refund = FeeRefund::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $refundPublicId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($refund->status !== 'pending') {
                throw new ConflictHttpException('Only pending refunds can be decided.');
            }
            if ((int) $refund->requested_by === (int) $actor->id) {
                throw new UnprocessableEntityHttpException('A different authorized user must decide this refund.');
            }
            $payment = FeePayment::query()
                ->where('institution_id', $institution->id)
                ->whereKey($refund->fee_payment_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($decision === 'reject') {
                $refund->forceFill([
                    'status' => 'rejected',
                    'decision_reason' => $reason,
                    'decided_by' => $actor->id,
                    'decided_at' => now(),
                ])->save();
                $this->audit->record('finance.refund.rejected', $actor, $institution, $refund, [], $request);

                return $refund;
            }

            $remaining = (int) $refund->amount_minor;
            $originals = DB::table('fee_payment_allocations as original')
                ->where('original.institution_id', $institution->id)
                ->where('original.fee_payment_id', $payment->id)
                ->whereIn('original.allocation_type', ['payment', 'credit'])
                ->orderByDesc('original.id')
                ->lockForUpdate()
                ->get();
            $creditRestored = 0;
            foreach ($originals as $original) {
                if ($remaining <= 0) {
                    break;
                }
                $alreadyReversed = abs((int) DB::table('fee_payment_allocations')
                    ->where('institution_id', $institution->id)
                    ->where('reverses_allocation_id', $original->id)
                    ->sum('amount_minor'));
                $available = max(0, (int) $original->amount_minor - $alreadyReversed);
                $amount = min($remaining, $available);
                if ($amount === 0) {
                    continue;
                }
                DB::table('fee_payment_allocations')->insert([
                    'institution_id' => $institution->id,
                    'fee_payment_id' => $payment->id,
                    'fee_invoice_id' => $original->fee_invoice_id,
                    'fee_refund_id' => $refund->id,
                    'reverses_allocation_id' => $original->id,
                    'allocation_type' => 'refund_reversal',
                    'amount_minor' => -$amount,
                    'created_by' => $actor->id,
                    'created_at' => now(),
                ]);
                if ($original->allocation_type === 'credit') {
                    $creditRestored += $amount;
                    DB::table('fee_student_credit_ledger')->insert([
                        'institution_id' => $institution->id,
                        'student_id' => $payment->student_id,
                        'fee_payment_id' => $payment->id,
                        'fee_invoice_id' => $original->fee_invoice_id,
                        'fee_refund_id' => $refund->id,
                        'entry_type' => 'application_reversal',
                        'amount_minor' => $amount,
                        'created_by' => $actor->id,
                        'created_at' => now(),
                    ]);
                }
                $invoice = FeeInvoice::query()
                    ->where('institution_id', $institution->id)
                    ->whereKey($original->fee_invoice_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $this->refreshInvoice($invoice);
                $remaining -= $amount;
            }

            $creditRefund = $creditRestored + $remaining;
            if ($creditRefund > 0) {
                $creditBalance = (int) DB::table('fee_student_credit_ledger')
                    ->where('institution_id', $institution->id)
                    ->where('fee_payment_id', $payment->id)
                    ->sum('amount_minor');
                if ($creditBalance < $creditRefund) {
                    throw new UnprocessableEntityHttpException('The payment has no remaining refundable balance.');
                }
                DB::table('fee_student_credit_ledger')->insert([
                    'institution_id' => $institution->id,
                    'student_id' => $payment->student_id,
                    'fee_payment_id' => $payment->id,
                    'fee_refund_id' => $refund->id,
                    'entry_type' => 'refund',
                    'amount_minor' => -$creditRefund,
                    'created_by' => $actor->id,
                    'created_at' => now(),
                ]);
            }

            $refund->forceFill([
                'status' => 'approved',
                'decision_reason' => $reason,
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ])->save();
            $payment->forceFill([
                'refunded_minor' => (int) $payment->refunded_minor + (int) $refund->amount_minor,
                'status' => ((int) $payment->refunded_minor + (int) $refund->amount_minor) >= (int) $payment->amount_minor
                    ? 'refunded'
                    : 'partially_refunded',
            ])->save();
            $this->audit->record('finance.refund.approved', $actor, $institution, $refund, [], $request);

            return $refund;
        });
    }

    public function adjustInvoice(
        Institution $institution,
        User $actor,
        string $invoicePublicId,
        array $data,
        Request $request,
    ): array {
        return DB::transaction(function () use ($institution, $actor, $invoicePublicId, $data, $request): array {
            $invoice = FeeInvoice::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $invoicePublicId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($invoice->status === 'void') {
                throw new UnprocessableEntityHttpException('Voided invoices cannot be adjusted.');
            }
            $adjustment = [
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'fee_invoice_id' => $invoice->id,
                'adjustment_type' => $data['type'],
                'amount_minor' => null,
                'previous_due_date' => null,
                'new_due_date' => null,
                'reason' => $data['reason'],
                'created_by' => $actor->id,
                'status' => 'pending',
                'decided_by' => null,
                'decided_at' => null,
                'decision_reason' => null,
                'created_at' => now(),
            ];
            if ($data['type'] === 'deadline_extension') {
                $newDueDate = CarbonImmutable::parse($data['new_due_date']);
                if (! $newDueDate->greaterThan(CarbonImmutable::parse($invoice->due_date))) {
                    throw new UnprocessableEntityHttpException('An extended due date must be later than the current due date.');
                }
                $adjustment['previous_due_date'] = $invoice->due_date->toDateString();
                $adjustment['new_due_date'] = $newDueDate->toDateString();
            } else {
                $amount = (int) $data['amount_minor'];
                $pendingAmount = (int) DB::table('fee_invoice_adjustments')
                    ->where('institution_id', $institution->id)
                    ->where('fee_invoice_id', $invoice->id)
                    ->where('status', 'pending')
                    ->whereIn('adjustment_type', $data['type'] === 'late_fee_waiver'
                        ? ['late_fee_waiver']
                        : ['discount', 'waiver'])
                    ->sum('amount_minor');
                $availableBalance = max(0, (int) $invoice->total_minor - (int) $invoice->settled_minor);
                $available = $data['type'] === 'late_fee_waiver'
                    ? min((int) $invoice->late_fee_minor - $pendingAmount, $availableBalance)
                    : max(0, $availableBalance - $pendingAmount);
                if ($amount > $available) {
                    throw new UnprocessableEntityHttpException('Adjustment exceeds the unpaid invoice balance.');
                }
                $adjustment['amount_minor'] = $amount;
            }
            DB::table('fee_invoice_adjustments')->insert($adjustment);
            $this->audit->record(
                'finance.invoice.adjustment_requested',
                $actor,
                $institution,
                $invoice,
                ['type' => $data['type'], 'reason' => $data['reason'], 'status' => 'pending'],
                $request,
            );

            return (array) DB::table('fee_invoice_adjustments')
                ->where('public_id', $adjustment['public_id'])
                ->first();
        });
    }

    public function decideAdjustment(
        Institution $institution,
        User $actor,
        string $adjustmentPublicId,
        string $decision,
        ?string $reason,
        Request $request,
    ): array {
        return DB::transaction(function () use (
            $institution,
            $actor,
            $adjustmentPublicId,
            $decision,
            $reason,
            $request,
        ): array {
            $adjustment = DB::table('fee_invoice_adjustments')
                ->where('institution_id', $institution->id)
                ->where('public_id', $adjustmentPublicId)
                ->lockForUpdate()
                ->first();
            if ($adjustment === null) {
                throw (new ModelNotFoundException())->setModel('FeeInvoiceAdjustment');
            }
            if ($adjustment->status !== 'pending') {
                throw new ConflictHttpException('Only pending invoice adjustments can be decided.');
            }
            if ((int) $adjustment->created_by === (int) $actor->id) {
                throw new UnprocessableEntityHttpException('A different authorized user must decide this adjustment.');
            }

            $invoice = FeeInvoice::query()
                ->where('institution_id', $institution->id)
                ->whereKey($adjustment->fee_invoice_id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($decision === 'approve') {
                if ($adjustment->adjustment_type === 'deadline_extension') {
                    if ($invoice->due_date->toDateString() !== $adjustment->previous_due_date) {
                        throw new ConflictHttpException('The invoice due date changed before this extension was approved.');
                    }
                    $invoice->due_date = $adjustment->new_due_date;
                } else {
                    $amount = (int) $adjustment->amount_minor;
                    $available = $adjustment->adjustment_type === 'late_fee_waiver'
                        ? min(
                            (int) $invoice->late_fee_minor,
                            max(0, (int) $invoice->total_minor - (int) $invoice->settled_minor),
                        )
                        : max(0, (int) $invoice->total_minor - (int) $invoice->settled_minor);
                    if ($amount > $available) {
                        throw new UnprocessableEntityHttpException('The adjustment now exceeds the unpaid invoice balance.');
                    }
                    if ($adjustment->adjustment_type === 'late_fee_waiver') {
                        $invoice->late_fee_minor = (int) $invoice->late_fee_minor - $amount;
                    } else {
                        $invoice->manual_discount_minor = (int) $invoice->manual_discount_minor + $amount;
                    }
                    $invoice->total_minor = max(
                        (int) $invoice->settled_minor,
                        (int) $invoice->amount_minor
                            - (int) $invoice->scholarship_discount_minor
                            - (int) $invoice->manual_discount_minor
                            + (int) $invoice->late_fee_minor,
                    );
                }
                $invoice->save();
                $this->refreshInvoice($invoice);
            }

            DB::table('fee_invoice_adjustments')
                ->where('id', $adjustment->id)
                ->update([
                    'status' => $decision === 'approve' ? 'approved' : 'rejected',
                    'decided_by' => $actor->id,
                    'decided_at' => now(),
                    'decision_reason' => $reason,
                ]);
            $this->audit->record(
                $decision === 'approve' ? 'finance.invoice.adjustment_approved' : 'finance.invoice.adjustment_rejected',
                $actor,
                $institution,
                $invoice,
                ['adjustment_id' => $adjustmentPublicId, 'type' => $adjustment->adjustment_type, 'reason' => $reason],
                $request,
            );

            return (array) DB::table('fee_invoice_adjustments')->where('id', $adjustment->id)->first();
        });
    }

    public function cancelReceipt(
        Institution $institution,
        User $actor,
        string $receiptPublicId,
        string $reason,
        Request $request,
    ): FeeReceipt {
        return DB::transaction(function () use (
            $institution,
            $actor,
            $receiptPublicId,
            $reason,
            $request,
        ): FeeReceipt {
            $receipt = FeeReceipt::query()
                ->where('institution_id', $institution->id)
                ->where('public_id', $receiptPublicId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($receipt->status !== 'issued') {
                throw new ConflictHttpException('Only active receipts can be cancelled.');
            }
            $payment = FeePayment::query()->whereKey($receipt->fee_payment_id)->firstOrFail();
            if ($payment->status !== 'refunded') {
                throw new UnprocessableEntityHttpException('A receipt can only be cancelled after a full refund.');
            }
            $receipt->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancellation_reason' => $reason,
            ])->save();
            $this->audit->record('finance.receipt.cancelled', $actor, $institution, $receipt, [], $request);

            return $receipt;
        });
    }

    public function receiptDetails(Institution $institution, string $receiptPublicId): array
    {
        $receipt = FeeReceipt::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $receiptPublicId)
            ->firstOrFail();
        $payment = FeePayment::query()
            ->where('institution_id', $institution->id)
            ->whereKey($receipt->fee_payment_id)
            ->firstOrFail();
        $student = Student::query()
            ->where('institution_id', $institution->id)
            ->whereKey($payment->student_id)
            ->firstOrFail();

        return [
            'public_id' => $receipt->public_id,
            'receipt_number' => $receipt->receipt_number,
            'amount_minor' => $receipt->amount_minor,
            'currency' => $receipt->currency,
            'snapshot' => $receipt->snapshot,
            'issued_at' => $receipt->issued_at->toIso8601String(),
            'issued_by_name' => DB::table('users')->where('id', $receipt->issued_by)->value('name'),
            'status' => $receipt->status,
            'cancelled_at' => $receipt->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $receipt->cancellation_reason,
            'payment' => [
                'public_id' => $payment->public_id,
                'status' => $payment->status,
                'payment_date' => $payment->payment_date->toDateString(),
            ],
            'student' => [
                'public_id' => $student->public_id,
                'student_number' => $student->student_number,
                'full_name' => $student->full_name,
            ],
        ];
    }

    public function applyLateFees(Institution $institution, CarbonImmutable $today, Request $request): int
    {
        return DB::transaction(function () use ($institution, $today, $request): int {
            $invoices = FeeInvoice::query()
                ->where('institution_id', $institution->id)
                ->whereIn('status', ['open', 'partial', 'overdue'])
                ->whereNull('late_fee_applied_at')
                ->whereDate('due_date', '<', $today)
                ->lockForUpdate()
                ->get();
            $applied = 0;
            foreach ($invoices as $invoice) {
                if (CarbonImmutable::parse($invoice->due_date)->addDays((int) $invoice->grace_days)->greaterThanOrEqualTo($today)) {
                    continue;
                }
                $category = FeeCategory::query()
                    ->where('institution_id', $institution->id)
                    ->whereKey($invoice->fee_category_id)
                    ->firstOrFail();
                $invoice->forceFill([
                    'late_fee_minor' => (int) $invoice->late_fee_minor + (int) $category->late_fee_minor,
                    'total_minor' => (int) $invoice->total_minor + (int) $category->late_fee_minor,
                    'late_fee_applied_at' => now(),
                    'status' => 'overdue',
                ])->save();
                $this->audit->record(
                    'finance.invoice.late_fee_applied',
                    null,
                    $institution,
                    $invoice,
                    ['late_fee_minor' => $category->late_fee_minor],
                    $request,
                );
                $applied++;
            }

            return $applied;
        });
    }

    private function filteredInvoiceQuery(Institution $institution, array $filters): Builder
    {
        return DB::table('fee_invoices as i')
            ->leftJoin('academic_years as y', function ($join): void {
                $join->on('y.id', '=', 'i.academic_year_id')->on('y.institution_id', '=', 'i.institution_id');
            })
            ->leftJoin('academic_classes as cl', function ($join): void {
                $join->on('cl.id', '=', 'i.class_id')->on('cl.institution_id', '=', 'i.institution_id');
            })
            ->where('i.institution_id', $institution->id)
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('i.status', $filters['status']))
            ->when(isset($filters['period']), fn (Builder $query) => $query->where('i.billing_period', $filters['period']))
            ->when(isset($filters['from_date']), fn (Builder $query) => $query->whereDate('i.issued_at', '>=', $filters['from_date']))
            ->when(isset($filters['to_date']), fn (Builder $query) => $query->whereDate('i.issued_at', '<=', $filters['to_date']))
            ->when(isset($filters['academic_year_public_id']), fn (Builder $query) => $query->where('y.public_id', $filters['academic_year_public_id']))
            ->when(isset($filters['class_public_id']), fn (Builder $query) => $query->where('cl.public_id', $filters['class_public_id']));
    }

    private function assignmentStudents(
        Institution $institution,
        FeeAssignment $assignment,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
    ): array {
        $query = DB::table('student_enrollments as e')
            ->join('students as s', function ($join): void {
                $join->on('s.id', '=', 'e.student_id')->on('s.institution_id', '=', 'e.institution_id');
            })
            ->join('academic_sessions as session', function ($join): void {
                $join->on('session.id', '=', 'e.academic_session_id')->on('session.institution_id', '=', 'e.institution_id');
            })
            ->where('e.institution_id', $institution->id)
            ->where('e.status', 'active')
            ->whereIn('s.status', ['admitted', 'active'])
            ->whereDate('session.starts_on', '<=', $periodEnd)
            ->whereDate('session.ends_on', '>=', $periodStart);
        if ($assignment->student_id !== null) {
            $query->where('e.student_id', $assignment->student_id);
        } else {
            $query->where('e.class_id', $assignment->class_id);
        }
        if ($assignment->academic_year_id !== null) {
            $query->where('session.academic_year_id', $assignment->academic_year_id);
        }

        return $query->select(
            'e.student_id',
            'e.academic_session_id',
            'e.class_id',
            'e.section_id',
            'session.academic_year_id',
            'session.starts_on',
        )
            ->orderBy('e.student_id')
            ->orderByDesc('session.starts_on')
            ->orderByDesc('e.started_on')
            ->get()
            ->unique('student_id')
            ->map(static fn (object $row): array => [
                'student_id' => (int) $row->student_id,
                'academic_session_id' => (int) $row->academic_session_id,
                'academic_year_id' => (int) $row->academic_year_id,
                'class_id' => (int) $row->class_id,
                'section_id' => $row->section_id === null ? null : (int) $row->section_id,
            ])
            ->values()
            ->all();
    }

    private function issueInvoice(
        Institution $institution,
        FeeAssignment $assignment,
        int $studentId,
        int $sessionId,
        int $academicYearId,
        int $classId,
        ?int $sectionId,
        CarbonImmutable $periodStart,
        string $billingPeriod,
    ): FeeInvoice {
        $category = $assignment->category;
        $amount = (int) ($assignment->amount_minor ?? $category->amount_minor);
        $dueDay = min((int) $category->due_day, $periodStart->daysInMonth);
        $dueDate = $periodStart->setDay($dueDay);
        $assignmentStart = CarbonImmutable::parse($assignment->starts_on);
        if ($dueDate->lessThan($assignmentStart)) {
            $dueDate = $assignmentStart;
        }
        $invoice = FeeInvoice::query()->firstOrCreate(
            [
                'institution_id' => $institution->id,
                'fee_assignment_id' => $assignment->id,
                'student_id' => $studentId,
                'billing_period' => $billingPeriod,
            ],
            [
                'public_id' => (string) Str::ulid(),
                'fee_category_id' => $category->id,
                'academic_session_id' => $sessionId,
                'academic_year_id' => $academicYearId,
                'class_id' => $classId,
                'section_id' => $sectionId,
                'category_name' => $category->name,
                'invoice_number' => 'INV-'.$periodStart->format('Ym').'-'.Str::upper(Str::random(12)),
                'currency' => 'BDT',
                'amount_minor' => $amount,
                'scholarship_discount_minor' => 0,
                'manual_discount_minor' => 0,
                'late_fee_minor' => 0,
                'total_minor' => $amount,
                'settled_minor' => 0,
                'due_date' => $dueDate,
                'grace_days' => $category->grace_days,
                'status' => 'open',
                'issued_at' => now(),
            ],
        );
        return $invoice;
    }

    private function applyApprovedScholarships(Institution $institution, FeeInvoice $invoice, ?User $actor): void
    {
        if ((int) $invoice->settled_minor > 0 || $invoice->status === 'void') {
            return;
        }
        $scholarships = DB::table('student_scholarships')
            ->where('institution_id', $institution->id)
            ->where('student_id', $invoice->student_id)
            ->where('academic_session_id', $invoice->academic_session_id)
            ->where('status', 'approved')
            ->whereDate('effective_from', '<=', $invoice->due_date)
            ->where(function ($query) use ($invoice): void {
                $query->whereNull('expires_on')->orWhereDate('expires_on', '>=', $invoice->due_date);
            })
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get();

        $currentDiscount = (int) DB::table('fee_scholarship_allocations')
            ->where('institution_id', $institution->id)
            ->where('fee_invoice_id', $invoice->id)
            ->sum('amount_minor');
        $discountLimit = max(0, (int) $invoice->amount_minor - (int) $invoice->manual_discount_minor);
        $remainingOnInvoice = max(0, $discountLimit - $currentDiscount);
        foreach ($scholarships as $scholarship) {
            if ($remainingOnInvoice <= 0) {
                break;
            }
            $existing = DB::table('fee_scholarship_allocations')
                ->where('institution_id', $institution->id)
                ->where('student_scholarship_id', $scholarship->id)
                ->where('fee_invoice_id', $invoice->id)
                ->exists();
            if ($existing) {
                continue;
            }
            if ($scholarship->amount_minor !== null) {
                $used = (int) DB::table('fee_scholarship_allocations')
                    ->where('institution_id', $institution->id)
                    ->where('student_scholarship_id', $scholarship->id)
                    ->sum('amount_minor');
                $cap = max(0, (int) $scholarship->amount_minor - $used);
                $amount = min($cap, $remainingOnInvoice);
            } else {
                $amount = min(
                    $remainingOnInvoice,
                    (int) floor((int) $invoice->amount_minor * (float) $scholarship->percentage / 100),
                );
            }
            if ($amount <= 0) {
                continue;
            }
            DB::table('fee_scholarship_allocations')->insert([
                'institution_id' => $institution->id,
                'student_scholarship_id' => $scholarship->id,
                'fee_invoice_id' => $invoice->id,
                'amount_minor' => $amount,
                'created_by' => $actor?->id,
                'created_at' => now(),
            ]);
            $remainingOnInvoice -= $amount;
        }
        $discount = (int) DB::table('fee_scholarship_allocations')
            ->where('institution_id', $institution->id)
            ->where('fee_invoice_id', $invoice->id)
            ->sum('amount_minor');
        $invoice->forceFill([
            'scholarship_discount_minor' => $discount,
            'total_minor' => max(
                0,
                (int) $invoice->amount_minor - $discount - (int) $invoice->manual_discount_minor + (int) $invoice->late_fee_minor,
            ),
        ])->save();
        $this->refreshInvoice($invoice);
    }

    private function applyScholarshipsAndCredit(
        Institution $institution,
        int $studentId,
        int $sessionId,
        ?User $actor,
    ): void {
        $invoices = FeeInvoice::query()
            ->where('institution_id', $institution->id)
            ->where('student_id', $studentId)
            ->where('academic_session_id', $sessionId)
            ->where('status', '<>', 'void')
            ->orderBy('due_date')
            ->orderBy('issued_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($invoices as $invoice) {
            $this->applyApprovedScholarships($institution, $invoice, $actor);
        }
        $creditInvoices = FeeInvoice::query()
            ->where('institution_id', $institution->id)
            ->where('student_id', $studentId)
            ->whereNotIn('status', ['void', 'paid'])
            ->whereRaw('total_minor > settled_minor')
            ->orderBy('due_date')
            ->orderBy('issued_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        foreach ($creditInvoices as $invoice) {
            $this->applyStudentCredit($institution, $invoice, $actor);
        }
    }

    private function netCollections(
        Institution $institution,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): int {
        $collected = (int) DB::table('fee_payments')
            ->where('institution_id', $institution->id)
            ->whereIn('status', ['verified', 'partially_refunded', 'refunded'])
            ->whereBetween('payment_date', [$from->toDateString(), $to->toDateString()])
            ->sum('amount_minor');
        $refunded = (int) DB::table('fee_refunds')
            ->where('institution_id', $institution->id)
            ->where('status', 'approved')
            ->whereBetween('decided_at', [$from->startOfDay(), $to->endOfDay()])
            ->sum('amount_minor');

        return $collected - $refunded;
    }

    private function applyStudentCredit(Institution $institution, FeeInvoice $invoice, ?User $actor): void
    {
        if ((int) $invoice->total_minor <= (int) $invoice->settled_minor || $invoice->status === 'void') {
            return;
        }
        $paymentIds = DB::table('fee_student_credit_ledger')
            ->where('institution_id', $institution->id)
            ->where('student_id', $invoice->student_id)
            ->distinct()
            ->orderBy('fee_payment_id')
            ->pluck('fee_payment_id');
        $creditPayments = FeePayment::query()
            ->where('institution_id', $institution->id)
            ->whereIn('id', $paymentIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        foreach ($creditPayments as $creditPayment) {
            $balance = (int) DB::table('fee_student_credit_ledger')
                ->where('institution_id', $institution->id)
                ->where('student_id', $invoice->student_id)
                ->where('fee_payment_id', $creditPayment->id)
                ->sum('amount_minor');
            $outstanding = max(0, (int) $invoice->total_minor - (int) $invoice->settled_minor);
            $amount = min($balance, $outstanding);
            if ($amount <= 0) {
                continue;
            }
            DB::table('fee_payment_allocations')->insert([
                'institution_id' => $institution->id,
                'fee_payment_id' => $creditPayment->id,
                'fee_invoice_id' => $invoice->id,
                'allocation_type' => 'credit',
                'amount_minor' => $amount,
                'created_by' => $actor?->id,
                'created_at' => now(),
            ]);
            DB::table('fee_student_credit_ledger')->insert([
                'institution_id' => $institution->id,
                'student_id' => $invoice->student_id,
                'fee_payment_id' => $creditPayment->id,
                'fee_invoice_id' => $invoice->id,
                'entry_type' => 'applied',
                'amount_minor' => -$amount,
                'created_by' => $actor?->id,
                'created_at' => now(),
            ]);
            $this->refreshInvoice($invoice);
        }
    }

    private function refreshInvoice(FeeInvoice $invoice): void
    {
        $settled = max(0, (int) DB::table('fee_payment_allocations')
            ->where('institution_id', $invoice->institution_id)
            ->where('fee_invoice_id', $invoice->id)
            ->sum('amount_minor'));
        $total = (int) $invoice->total_minor;
        $invoice->forceFill([
            'settled_minor' => min($settled, $total),
            'status' => $settled >= $total
                ? 'paid'
                : ($settled > 0
                    ? 'partial'
                    : (CarbonImmutable::parse($invoice->due_date)->addDays((int) $invoice->grace_days)->isBefore(today())
                        ? 'overdue'
                        : 'open')),
        ])->save();
    }
}
