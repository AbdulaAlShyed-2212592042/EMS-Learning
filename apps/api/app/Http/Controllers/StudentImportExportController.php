<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportStudentsRequest;
use App\Http\Requests\SearchStudentsRequest;
use App\Models\Institution;
use App\Models\Student;
use App\Services\AuditLogger;
use App\Services\StudentCsvImportService;
use App\Services\StudentQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    private static function spreadsheetSafe(string $value): string
    {
        return preg_match('/^[\s]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
