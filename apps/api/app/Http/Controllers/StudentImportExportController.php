<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportStudentsRequest;
use App\Http\Requests\SearchStudentsRequest;
use App\Models\Institution;
use App\Models\Student;
use App\Services\AuditLogger;
use App\Services\StudentCsvImportService;
use App\Services\StudentQuery;
use App\Services\StudentXlsxImportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class StudentImportExportController
{
    public function import(
        ImportStudentsRequest $request,
        StudentCsvImportService $importer,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $result = $importer->import(
            $institution,
            $request->user(),
            $request->file('file'),
            $request,
        );
        $auditLogger->record(
            'student.bulk_import_completed',
            $request->user(),
            $institution,
            $institution,
            ['imported' => $result['imported'], 'failed' => count($result['errors'])],
            $request,
        );

        return response()->json(['data' => $result]);
    }

    public function export(
        SearchStudentsRequest $request,
        StudentQuery $students,
        AuditLogger $auditLogger,
    ): StreamedResponse {
        $institution = $this->institution($request);
        $query = $students->build($institution, $request->validated())
            ->reorder('id');
        $count = (clone $query)->count();
        $auditLogger->record(
            'student.exported',
            $request->user(),
            $institution,
            $institution,
            ['format' => 'csv', 'count' => $count, 'filters' => $request->validated()],
            $request,
        );

        return response()->streamDownload(static function () use ($query): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, [
                'student_number',
                'full_name',
                'full_name_bn',
                'gender',
                'date_of_birth',
                'birth_registration_number',
                'phone',
                'email',
                'address',
                'guardian_name',
                'guardian_relationship',
                'guardian_phone',
                'academic_session',
                'class',
                'section',
                'group',
                'shift',
                'roll_number',
                'status',
            ], ',', '"', '');

            $query->chunkById(500, static function ($batch) use ($output): void {
                foreach ($batch as $student) {
                    $guardian = $student->guardians->first(
                        static fn ($item): bool => (bool) $item->pivot->is_primary,
                    ) ?? $student->guardians->first();
                    $enrollment = $student->enrollments->first();
                    $values = [
                        $student->student_number,
                        $student->full_name,
                        $student->full_name_bn,
                        $student->gender,
                        $student->date_of_birth->toDateString(),
                        $student->birth_registration_number,
                        $student->phone,
                        $student->email,
                        $student->address,
                        $guardian?->full_name,
                        $guardian?->pivot->relationship,
                        $guardian?->phone,
                        $enrollment?->academicSession?->name,
                        $enrollment?->academicClass?->name,
                        $enrollment?->section?->name,
                        $enrollment?->academicGroup?->name,
                        $enrollment?->shift?->name,
                        $enrollment?->roll_number,
                        $student->status,
                    ];

                    fputcsv($output, array_map(
                        static fn ($value): string => self::spreadsheetSafe((string) ($value ?? '')),
                        $values,
                    ), ',', '"', '');
                }
            });

            fclose($output);
        }, 'ems-students-'.now()->format('Ymd').'.csv', [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function importXlsx(
        ImportStudentsRequest $request,
        StudentXlsxImportService $importer,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $result = $importer->import(
            $institution,
            $request->user(),
            $request->file('file'),
            $request,
        );
        $auditLogger->record(
            'student.bulk_import_completed',
            $request->user(),
            $institution,
            $institution,
            ['format' => 'xlsx', 'imported' => $result['imported'], 'failed' => count($result['errors'])],
            $request,
        );
        return response()->json(['data' => $result]);
    }

    public function exportXlsx(
        SearchStudentsRequest $request,
        StudentQuery $students,
        AuditLogger $auditLogger,
    ): StreamedResponse {
        $institution = $this->institution($request);
        $query = $students->build($institution, $request->validated())->reorder('id');
        $count = (clone $query)->count();
        $auditLogger->record(
            'student.exported',
            $request->user(),
            $institution,
            $institution,
            ['format' => 'xlsx', 'count' => $count, 'filters' => $request->validated()],
            $request,
        );

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $headers = [
            'student_number', 'full_name', 'full_name_bn', 'gender', 'date_of_birth',
            'birth_registration_number', 'phone', 'email', 'address', 'guardian_name',
            'guardian_relationship', 'guardian_phone', 'academic_session_id', 'class_id',
            'section_id', 'group_id', 'shift_id', 'roll_number', 'status',
        ];
        $sheet->fromArray($headers, null, 'A1');
        $rowNumber = 2;
        $query->chunkById(500, function ($batch) use ($sheet, &$rowNumber): void {
            foreach ($batch as $student) {
                $guardian = $student->guardians->first(
                    static fn ($item): bool => (bool) $item->pivot->is_primary,
                ) ?? $student->guardians->first();
                $enrollment = $student->enrollments->first();
                $values = [
                    $student->student_number,
                    $student->full_name,
                    $student->full_name_bn,
                    $student->gender,
                    $student->date_of_birth?->toDateString(),
                    $student->birth_registration_number,
                    $student->phone,
                    $student->email,
                    $student->address,
                    $guardian?->full_name,
                    $guardian?->pivot->relationship,
                    $guardian?->phone,
                    $enrollment?->academicSession?->public_id,
                    $enrollment?->academicClass?->public_id,
                    $enrollment?->section?->public_id,
                    $enrollment?->academicGroup?->public_id,
                    $enrollment?->shift?->public_id,
                    $enrollment?->roll_number,
                    $student->status,
                ];
                foreach ($values as $columnIndex => $value) {
                    $safe = self::spreadsheetSafe((string) ($value ?? ''));
                    $coordinate = Coordinate::stringFromColumnIndex($columnIndex + 1).$rowNumber;
                    $sheet->setCellValue($coordinate, $safe);
                }
                $rowNumber++;
            }
        });
        $sheet->freezePane('A2');
        $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
        $sheet->getStyle('A1:S1')->getFont()->setBold(true);

        return response()->streamDownload(static function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 'ems-students-'.now()->format('Ymd').'.xlsx', [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportPdf(
        SearchStudentsRequest $request,
        StudentQuery $students,
        AuditLogger $auditLogger,
    ): Response {
        $institution = $this->institution($request);
        $query = $students->build($institution, $request->validated())->reorder('id');
        $count = (clone $query)->count();
        $auditLogger->record(
            'student.exported',
            $request->user(),
            $institution,
            $institution,
            ['format' => 'pdf', 'count' => $count, 'filters' => $request->validated()],
            $request,
        );

        $records = [];
        $query->with(['guardians', 'enrollments.academicSession', 'enrollments.academicClass', 'enrollments.section', 'enrollments.academicGroup', 'enrollments.shift'])
            ->chunkById(500, static function ($batch) use (&$records): void {
                foreach ($batch as $student) {
                    $guardian = $student->guardians->first(
                        static fn ($item): bool => (bool) $item->pivot->is_primary,
                    ) ?? $student->guardians->first();
                    $enrollment = $student->enrollments->first();
                    $records[] = [
                        'student_number' => $student->student_number,
                        'full_name' => $student->full_name,
                        'full_name_bn' => $student->full_name_bn,
                        'guardian_name' => $guardian?->full_name,
                        'guardian_phone' => $guardian?->phone,
                        'session' => $enrollment?->academicSession?->name,
                        'class' => $enrollment?->academicClass?->name,
                        'section' => $enrollment?->section?->name,
                        'roll_number' => $enrollment?->roll_number,
                        'status' => $student->status,
                    ];
                }
            });

        return Pdf::loadView('students.register', [
            'institution' => $institution,
            'records' => $records,
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'landscape')
            ->setOptions(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false])
            ->download('ems-students-'.now()->format('Ymd').'.pdf');
    }

    private static function spreadsheetSafe(string $value): string
    {
        return preg_match('/^[\s]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
