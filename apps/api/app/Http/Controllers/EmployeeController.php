<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApplyEmployeeLeaveRequest;
use App\Http\Requests\EmployeeLifecycleRequest;
use App\Http\Requests\RejectEmployeeLeaveRequest;
use App\Http\Requests\SearchEmployeeLeavesRequest;
use App\Http\Requests\SearchEmployeesRequest;
use App\Http\Requests\StoreEmployeeRequest;
use App\Http\Requests\TransferEmployeeRequest;
use App\Http\Requests\UpdateEmployeeRequest;
use App\Http\Requests\UpdateEmployeeTeachingAssignmentsRequest;
use App\Models\Employee;
use App\Models\EmployeeLeaveApplication;
use App\Models\EmployeePayrollEntry;
use App\Models\EmployeeSalaryProfile;
use App\Models\Institution;
use App\Services\EmployeeManagementService;
use App\Services\EmployeeQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class EmployeeController
{
    public function index(SearchEmployeesRequest $request, EmployeeQuery $employees): JsonResponse
    {
        $paginator = $employees->build(
            $this->institution($request),
            $request->validated(),
        )->paginate((int) $request->validated('per_page', 25))->withQueryString();

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(fn (Employee $employee): array => $this->summary($employee))
                ->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(
        StoreEmployeeRequest $request,
        EmployeeManagementService $management,
    ): JsonResponse {
        $employee = $management->register(
            $this->institution($request),
            $request->user(),
            $request->validated(),
            $request,
        );

        return response()->json([
            'data' => $this->summary($employee, true, $this->canReadDocuments($request)),
        ], 201);
    }

    public function me(Request $request, EmployeeManagementService $management): JsonResponse
    {
        $employee = Employee::query()
            ->where('institution_id', $this->institution($request)->id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        return response()->json([
            'data' => $this->summary(
                $management->loadProfile($employee),
                true,
                $this->canReadDocuments($request),
            ),
        ]);
    }

    public function show(
        Request $request,
        string $employee,
        EmployeeManagementService $management,
    ): JsonResponse {
        $record = $management->findEmployee($this->institution($request), $employee);

        return response()->json([
            'data' => $this->summary(
                $management->loadProfile($record),
                true,
                $this->canReadDocuments($request),
            ),
        ]);
    }

    public function update(
        UpdateEmployeeRequest $request,
        string $employee,
        EmployeeManagementService $management,
    ): JsonResponse {
        $record = $management->findEmployee($this->institution($request), $employee);
        $updated = $management->updateProfile(
            $record,
            $this->institution($request),
            $request->user(),
            $request->validated(),
            $request,
        );

        return response()->json([
            'data' => $this->summary($updated, true, $this->canReadDocuments($request)),
        ]);
    }

    public function updateTeachingAssignments(
        UpdateEmployeeTeachingAssignmentsRequest $request,
        string $employee,
        EmployeeManagementService $management,
    ): JsonResponse {
        $updated = $management->replaceTeachingAssignments(
            $this->institution($request),
            $employee,
            $request->user(),
            $request->validated('teaching_assignments', []),
            $request,
        );

        return response()->json([
            'data' => $this->summary($updated, true, $this->canReadDocuments($request)),
        ]);
    }

    public function transfer(
        TransferEmployeeRequest $request,
        string $employee,
        EmployeeManagementService $management,
    ): JsonResponse {
        $updated = $management->transfer(
            $this->institution($request),
            $employee,
            $request->user(),
            $request->validated(),
            $request,
        );

        return response()->json([
            'data' => $this->summary($updated, true, $this->canReadDocuments($request)),
        ]);
    }

    public function resign(
        EmployeeLifecycleRequest $request,
        string $employee,
        EmployeeManagementService $management,
    ): JsonResponse {
        $updated = $management->endEmployment(
            $this->institution($request),
            $employee,
            $request->user(),
            $request->validated(),
            'resigned',
            $request,
        );

        return response()->json([
            'data' => $this->summary($updated, true, $this->canReadDocuments($request)),
        ]);
    }

    public function terminate(
        EmployeeLifecycleRequest $request,
        string $employee,
        EmployeeManagementService $management,
    ): JsonResponse {
        $updated = $management->endEmployment(
            $this->institution($request),
            $employee,
            $request->user(),
            $request->validated(),
            'terminated',
            $request,
        );

        return response()->json([
            'data' => $this->summary($updated, true, $this->canReadDocuments($request)),
        ]);
    }

    public function payrollIndex(Request $request): JsonResponse
    {
        $institution = $this->institution($request);
        $month = $request->validate([
            'period_month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'status' => ['nullable', Rule::in(['draft', 'approved', 'paid'])],
        ]);

        $query = EmployeePayrollEntry::query()
            ->where('institution_id', $institution->id)
            ->with('employee:id,public_id,employee_number,full_name')
            ->orderByDesc('period_month')
            ->orderBy('employee_id');
        if (! empty($month['period_month'])) {
            $query->where('period_month', $month['period_month']);
        }
        if (! empty($month['status'])) {
            $query->where('status', $month['status']);
        }

        $entries = $query->paginate((int) $request->integer('per_page', 25));
        return response()->json([
            'data' => $entries->getCollection()->map(static fn (EmployeePayrollEntry $entry): array => [
                'id' => $entry->public_id,
                'employee' => [
                    'id' => $entry->employee->public_id,
                    'employee_number' => $entry->employee->employee_number,
                    'name' => $entry->employee->full_name,
                ],
                'period_month' => $entry->period_month,
                'base_salary_minor' => $entry->base_salary_minor,
                'allowances_minor' => $entry->allowances_minor,
                'bonus_minor' => $entry->bonus_minor,
                'deductions_minor' => $entry->deductions_minor,
                'net_salary_minor' => $entry->net_salary_minor,
                'status' => $entry->status,
            ])->values(),
            'meta' => [
                'current_page' => $entries->currentPage(),
                'last_page' => $entries->lastPage(),
                'per_page' => $entries->perPage(),
                'total' => $entries->total(),
            ],
        ]);
    }

    public function storePayroll(Request $request): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'employee_public_id' => ['required', 'string', 'size:26'],
            'period_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'allowances_minor' => ['sometimes', 'integer', 'min:0'],
            'bonus_minor' => ['sometimes', 'integer', 'min:0'],
            'deductions_minor' => ['sometimes', 'integer', 'min:0'],
        ]);
        $employee = Employee::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $data['employee_public_id'])
            ->first();
        if ($employee === null) {
            throw ValidationException::withMessages(['employee_public_id' => ['Employee not found.']]);
        }
        $profile = EmployeeSalaryProfile::query()
            ->where('institution_id', $institution->id)
            ->where('employee_id', $employee->id)
            ->where('status', 'active')
            ->whereDate('effective_from', '<=', $data['period_month'].'-01')
            ->orderByDesc('effective_from')
            ->first();
        if ($profile === null) {
            throw ValidationException::withMessages(['employee_public_id' => ['The employee has no effective salary profile.']]);
        }
        if (EmployeePayrollEntry::query()
            ->where('institution_id', $institution->id)
            ->where('employee_id', $employee->id)
            ->where('period_month', $data['period_month'])
            ->exists()) {
            throw ValidationException::withMessages(['period_month' => ['A payroll entry already exists for this employee and month.']]);
        }

        $base = (int) $profile->monthly_salary_minor;
        $allowances = (int) ($data['allowances_minor'] ?? 0);
        $bonus = (int) ($data['bonus_minor'] ?? 0);
        $deductions = (int) ($data['deductions_minor'] ?? 0);
        $net = $base + $allowances + $bonus - $deductions;
        if ($net < 0) {
            throw ValidationException::withMessages(['deductions_minor' => ['Deductions cannot exceed gross salary.']]);
        }

        $entry = EmployeePayrollEntry::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'employee_id' => $employee->id,
            'period_month' => $data['period_month'],
            'base_salary_minor' => $base,
            'allowances_minor' => $allowances,
            'bonus_minor' => $bonus,
            'deductions_minor' => $deductions,
            'net_salary_minor' => $net,
            'status' => 'draft',
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => [
            'id' => $entry->public_id,
            'net_salary_minor' => $entry->net_salary_minor,
            'status' => $entry->status,
        ]], 201);
    }

    public function approvePayroll(Request $request, string $entry): JsonResponse
    {
        $institution = $this->institution($request);
        $record = EmployeePayrollEntry::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $entry)
            ->first();
        if ($record === null) {
            return response()->json(['message' => 'Payroll entry not found.'], 404);
        }
        $record->forceFill([
            'status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ])->save();
        return response()->json(['data' => [
            'id' => $record->public_id,
            'status' => $record->status,
        ]]);
    }

    public function storeSalary(Request $request, string $employee): JsonResponse
    {
        $institution = $this->institution($request);
        $record = Employee::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $employee)
            ->first();
        if ($record === null) {
            return response()->json(['message' => 'Employee not found.'], 404);
        }
        $data = $request->validate([
            'monthly_salary' => ['required', 'integer', 'min:0'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ]);

        DB::transaction(function () use ($institution, $record, $data): void {
            EmployeeSalaryProfile::query()
                ->where('institution_id', $institution->id)
                ->where('employee_id', $record->id)
                ->where('status', 'active')
                ->update(['status' => 'superseded']);
            EmployeeSalaryProfile::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'employee_id' => $record->id,
                'monthly_salary_minor' => $data['monthly_salary'],
                'currency' => 'BDT',
                'effective_from' => $data['effective_from'],
                'status' => 'active',
            ]);
        });

        return response()->json(['data' => [
            'employee_id' => $record->public_id,
            'monthly_salary_minor' => $data['monthly_salary'],
            'currency' => 'BDT',
            'effective_from' => $data['effective_from'],
        ]], 201);
    }

    public function leaveIndex(SearchEmployeeLeavesRequest $request): JsonResponse
    {
        $institution = $this->institution($request);
        $membership = $request->attributes->get('currentMembership');
        $query = EmployeeLeaveApplication::query()
            ->where('institution_id', $institution->id)
            ->with(['employee', 'submitter', 'decider'])
            ->orderByDesc('starts_on')
            ->orderByDesc('id');

        if (! $membership->hasPermission('employees.leave.manage')) {
            $query->whereHas('employee', fn ($employees) => $employees
                ->where('user_id', $request->user()->id));
        }
        if ($request->validated('status') !== null) {
            $query->where('status', $request->validated('status'));
        }
        if ($request->validated('employee_public_id') !== null) {
            $query->whereHas('employee', fn ($employees) => $employees
                ->where('public_id', $request->validated('employee_public_id')));
        }

        $paginator = $query->paginate((int) $request->validated('per_page', 25))
            ->withQueryString();

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(fn (EmployeeLeaveApplication $leave): array => $this->leaveSummary($leave))
                ->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function applyLeave(
        ApplyEmployeeLeaveRequest $request,
        string $employee,
        EmployeeManagementService $management,
    ): JsonResponse {
        $membership = $request->attributes->get('currentMembership');
        $leave = $management->applyLeave(
            $this->institution($request),
            $employee,
            $request->user(),
            $request->validated(),
            $membership->hasPermission('employees.leave.manage'),
            $request,
        );

        return response()->json(['data' => $this->leaveSummary($leave)], 201);
    }

    public function approveLeave(
        Request $request,
        string $leave,
        EmployeeManagementService $management,
    ): JsonResponse {
        $application = $management->decideLeave(
            $this->institution($request),
            $leave,
            $request->user(),
            'approved',
            null,
            $request,
        );

        return response()->json(['data' => $this->leaveSummary($application)]);
    }

    public function rejectLeave(
        RejectEmployeeLeaveRequest $request,
        string $leave,
        EmployeeManagementService $management,
    ): JsonResponse {
        $application = $management->decideLeave(
            $this->institution($request),
            $leave,
            $request->user(),
            'rejected',
            $request->validated('reason'),
            $request,
        );

        return response()->json(['data' => $this->leaveSummary($application)]);
    }

    private function summary(Employee $employee, bool $details = false, bool $includeDocuments = false): array
    {
        $data = [
            'id' => $employee->public_id,
            'employee_number' => $employee->employee_number,
            'employee_type' => $employee->employee_type,
            'full_name' => $employee->full_name,
            'full_name_bn' => $employee->full_name_bn,
            'gender' => $employee->gender,
            'date_of_birth' => $employee->date_of_birth?->toDateString(),
            'phone' => $employee->phone,
            'email' => $employee->email,
            'address' => $employee->address,
            'department' => $employee->department,
            'designation' => $employee->designation,
            'employment_type' => $employee->employment_type,
            'joined_on' => $employee->joined_on->toDateString(),
            'status' => $employee->status,
            'photo_available' => $employee->photo_path !== null,
            'photo_url' => $employee->photo_path === null
                ? null
                : '/api/v1/employees/'.$employee->public_id.'/photo',
            'linked_user' => $employee->relationLoaded('linkedUser') && $employee->linkedUser !== null
                ? [
                    'id' => $employee->linkedUser->public_id,
                    'name' => $employee->linkedUser->name,
                    'email' => $employee->linkedUser->email,
                ]
                : null,
        ];

        if ($details) {
            $data['qualifications'] = $employee->qualifications
                ->map(static fn ($qualification): array => [
                    'id' => $qualification->public_id,
                    'qualification' => $qualification->qualification,
                    'field_of_study' => $qualification->field_of_study,
                    'institution_name' => $qualification->institution_name,
                    'year_completed' => $qualification->year_completed,
                    'result' => $qualification->result,
                ])->values();
            $data['teaching_assignments'] = $employee->teachingAssignments
                ->map(static fn ($assignment): array => [
                    'id' => $assignment->public_id,
                    'academic_session' => [
                        'id' => $assignment->academicSession->public_id,
                        'name' => $assignment->academicSession->name,
                    ],
                    'class' => [
                        'id' => $assignment->academicClass->public_id,
                        'name' => $assignment->academicClass->name,
                    ],
                    'section' => $assignment->section === null
                        ? null
                        : [
                            'id' => $assignment->section->public_id,
                            'name' => $assignment->section->name,
                        ],
                    'subject_name' => $assignment->subject_name,
                    'subject' => $assignment->subject === null
                        ? null
                        : [
                            'id' => $assignment->subject->public_id,
                            'code' => $assignment->subject->code,
                            'name' => $assignment->subject->name,
                        ],
                    'starts_on' => $assignment->starts_on->toDateString(),
                    'ends_on' => $assignment->ends_on?->toDateString(),
                ])->values();
            $data['employment_history'] = $employee->employmentHistory
                ->map(static fn ($history): array => [
                    'id' => $history->public_id,
                    'department' => $history->department,
                    'designation' => $history->designation,
                    'employment_type' => $history->employment_type,
                    'starts_on' => $history->starts_on->toDateString(),
                    'ends_on' => $history->ends_on?->toDateString(),
                    'reason' => $history->reason,
                ])->values();
            $data['status_history'] = $employee->statusHistory
                ->map(static fn ($history): array => [
                    'from' => $history->from_status,
                    'to' => $history->to_status,
                    'effective_on' => $history->effective_on->toDateString(),
                    'reason' => $history->reason,
                    'changed_at' => $history->occurred_at->toIso8601String(),
                ])->values();
            if ($includeDocuments) {
                $data['documents'] = $employee->documents
                    ->map(static fn ($document): array => [
                    'id' => $document->public_id,
                    'category' => $document->category,
                    'original_name' => $document->original_name,
                    'mime_type' => $document->mime_type,
                    'byte_size' => $document->byte_size,
                    'uploaded_at' => $document->created_at?->toIso8601String(),
                    'download_url' => '/api/v1/employees/'.$employee->public_id
                        .'/documents/'.$document->public_id.'/download',
                    ])->values();
            }
            $data['leave_applications'] = $employee->leaveApplications
                ->map(fn (EmployeeLeaveApplication $leave): array => $this->leaveSummary($leave))
                ->values();
        }

        return $data;
    }

    private function leaveSummary(EmployeeLeaveApplication $leave): array
    {
        return [
            'id' => $leave->public_id,
            'employee' => $leave->relationLoaded('employee')
                ? [
                    'id' => $leave->employee->public_id,
                    'employee_number' => $leave->employee->employee_number,
                    'full_name' => $leave->employee->full_name,
                ]
                : null,
            'leave_type' => $leave->leave_type,
            'starts_on' => $leave->starts_on->toDateString(),
            'ends_on' => $leave->ends_on->toDateString(),
            'reason' => $leave->reason,
            'status' => $leave->status,
            'submitted_by' => $leave->relationLoaded('submitter')
                ? $leave->submitter->name
                : null,
            'decided_by' => $leave->relationLoaded('decider')
                ? $leave->decider?->name
                : null,
            'decision_reason' => $leave->decision_reason,
            'decided_at' => $leave->decided_at?->toIso8601String(),
        ];
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }

    private function canReadDocuments(Request $request): bool
    {
        return $request->attributes
            ->get('currentMembership')
            ->hasPermission('employees.documents.read');
    }
}
