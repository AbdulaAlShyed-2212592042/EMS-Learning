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
use App\Models\Institution;
use App\Services\EmployeeManagementService;
use App\Services\EmployeeQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
