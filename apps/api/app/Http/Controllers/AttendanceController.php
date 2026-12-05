<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceReportRequest;
use App\Http\Requests\SearchEmployeeAttendanceRequest;
use App\Http\Requests\SearchStudentAttendanceRequest;
use App\Http\Requests\StoreEmployeeAttendanceRequest;
use App\Http\Requests\StoreStudentAttendanceRequest;
use App\Models\Institution;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AttendanceController
{
    public function students(
        SearchStudentAttendanceRequest $request,
        AttendanceService $attendance,
    ): JsonResponse {
        return response()->json(
            $attendance->studentRoster($this->institution($request), $request->validated()),
        );
    }

    public function storeStudents(
        StoreStudentAttendanceRequest $request,
        AttendanceService $attendance,
    ): JsonResponse {
        return response()->json(
            $attendance->recordStudents(
                $this->institution($request),
                $request->user(),
                $request->validated(),
                $request,
            ),
        );
    }

    public function employees(
        SearchEmployeeAttendanceRequest $request,
        AttendanceService $attendance,
    ): JsonResponse {
        return response()->json(
            $attendance->employeeRoster(
                $this->institution($request),
                $request->validated('attendance_date'),
            ),
        );
    }

    public function storeEmployees(
        StoreEmployeeAttendanceRequest $request,
        AttendanceService $attendance,
    ): JsonResponse {
        return response()->json(
            $attendance->recordEmployees(
                $this->institution($request),
                $request->user(),
                $request->validated(),
                $request,
            ),
        );
    }

    public function reports(
        AttendanceReportRequest $request,
        AttendanceService $attendance,
    ): JsonResponse {
        return response()->json(
            $attendance->report($this->institution($request), $request->validated()),
        );
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
