<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceReportRequest;
use App\Http\Requests\SearchEmployeeAttendanceRequest;
use App\Http\Requests\SearchStudentAttendanceRequest;
use App\Http\Requests\StoreEmployeeAttendanceRequest;
use App\Http\Requests\StoreStudentAttendanceRequest;
use App\Models\Institution;
use App\Services\AttendanceService;
use App\Services\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function personal(Request $request, AttendanceService $attendance): JsonResponse
    {
        return response()->json([
            'data' => $attendance->personalAttendance($this->institution($request), $request->user())['data'],
        ]);
    }

    public function exportPdf(
        AttendanceReportRequest $request,
        AttendanceService $attendance,
        AuditLogger $auditLogger,
    ): Response {
        $institution = $this->institution($request);
        $data = $attendance->report($institution, $request->validated())['data'];
        $auditLogger->record(
            'attendance.report_exported',
            $request->user(),
            $institution,
            $institution,
            ['format' => 'pdf', 'scope' => $data['scope'], 'from' => $data['from'], 'to' => $data['to']],
            $request,
        );

        return Pdf::loadView('attendance.report', [
            'institution' => $institution,
            'data' => $data,
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'landscape')
            ->setOptions(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false])
            ->download('ems-attendance-'.$data['scope'].'-'.$data['from'].'-'.$data['to'].'.pdf');
    }

    public function exportXlsx(
        AttendanceReportRequest $request,
        AttendanceService $attendance,
        AuditLogger $auditLogger,
    ): StreamedResponse {
        $institution = $this->institution($request);
        $data = $attendance->report($institution, $request->validated())['data'];
        $auditLogger->record(
            'attendance.report_exported',
            $request->user(),
            $institution,
            $institution,
            ['format' => 'xlsx', 'scope' => $data['scope'], 'from' => $data['from'], 'to' => $data['to']],
            $request,
        );

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Attendance');
        $sheet->fromArray([
            ['Institution', $institution->name],
            ['Scope', $data['scope']],
            ['From', $data['from']],
            ['To', $data['to']],
            [],
            ['Date', 'Present', 'Absent', 'Late'],
        ], null, 'A1');

        $rowNumber = 7;
        $dates = collect($data['summary'])->pluck('date')->unique()->sort()->values();
        foreach ($dates as $date) {
            $summary = collect($data['summary'])->where('date', $date);
            $sheet->fromArray([[
                $date,
                (int) (($summary->firstWhere('status', 'present')['count'] ?? 0)),
                (int) (($summary->firstWhere('status', 'absent')['count'] ?? 0)),
                (int) (($summary->firstWhere('status', 'late')['count'] ?? 0)),
            ]], null, 'A'.$rowNumber);
            $rowNumber++;
        }

        $rowNumber += 2;
        $sheet->setCellValue('A'.$rowNumber, 'Recorded absences');
        $rowNumber++;
        $absentHeaders = $data['scope'] === 'student'
            ? ['Date', 'Student ID', 'Name', 'Class', 'Section', 'Roll']
            : ['Date', 'Employee ID', 'Name'];
        $sheet->fromArray([$absentHeaders], null, 'A'.$rowNumber);
        $rowNumber++;
        foreach ($data['absent']['data'] as $record) {
            $values = $data['scope'] === 'student'
                ? [$record['date'], $record['student_number'], $record['full_name'], $record['class'], $record['section'], $record['roll_number']]
                : [$record['date'], $record['employee_number'], $record['full_name']];
            $sheet->fromArray([$values], null, 'A'.$rowNumber);
            $rowNumber++;
        }
        $sheet->freezePane('A7');
        $sheet->setAutoFilter('A6:D'.max(6, $rowNumber - 1));

        return response()->streamDownload(static function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 'ems-attendance-'.$data['scope'].'-'.$data['from'].'-'.$data['to'].'.xlsx', [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
