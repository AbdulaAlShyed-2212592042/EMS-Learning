<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\User;
use App\Support\StudentAdmissionRules;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class StudentCsvImportService
{
    private const MAX_ROWS = 1000;

    private const REQUIRED_HEADERS = [
        'full_name',
        'gender',
        'date_of_birth',
        'academic_session_id',
        'class_id',
        'roll_number',
    ];

    public function __construct(private readonly StudentAdmissionService $admissions) {}

    public function import(
        Institution $institution,
        User $actor,
        UploadedFile $file,
        Request $request,
    ): array {
        $stream = fopen($file->getRealPath(), 'rb');
        if ($stream === false) {
            throw new RuntimeException('The uploaded CSV file could not be opened.');
        }

        try {
            return $this->process($stream, $institution, $actor, $request);
        } finally {
            fclose($stream);
        }
    }

    private function process($stream, Institution $institution, User $actor, Request $request): array
    {
        $headers = fgetcsv($stream, null, ',', '"', '');
        if (! is_array($headers) || $headers === []) {
            throw ValidationException::withMessages(['file' => ['The CSV file must contain a header row.']]);
        }

        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(static fn ($header): string => trim((string) $header), $headers);
        if (count($headers) !== count(array_unique($headers))) {
            throw ValidationException::withMessages(['file' => ['CSV column names must be unique.']]);
        }

        $missing = array_values(array_diff(self::REQUIRED_HEADERS, $headers));
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'file' => ['Required CSV columns are missing: '.implode(', ', $missing).'.'],
            ]);
        }

        $result = ['imported' => 0, 'errors' => []];
        $rowNumber = 1;
        while (($columns = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $rowNumber++;
            if (count(array_filter($columns, static fn ($value): bool => trim((string) $value) !== '')) === 0) {
                continue;
            }
            if ($rowNumber > self::MAX_ROWS + 1) {
                $result['errors'][] = [
                    'row' => $rowNumber,
                    'errors' => ['The file exceeds the maximum of '.self::MAX_ROWS.' student rows.'],
                ];
                break;
            }
            if (count($columns) !== count($headers)) {
                $result['errors'][] = [
                    'row' => $rowNumber,
                    'errors' => ['The row has a different number of values than the header.'],
                ];
                continue;
            }

            $row = array_combine($headers, array_map(
                static fn ($value): ?string => trim((string) $value) === '' ? null : trim((string) $value),
                $columns,
            ));
            $data = $this->admissionData($row);
            $validator = Validator::make($data, StudentAdmissionRules::admission($institution));
            if ($validator->fails()) {
                $result['errors'][] = ['row' => $rowNumber, 'errors' => $validator->errors()->all()];
                continue;
            }

            try {
                $this->admissions->admit($institution, $actor, $validator->validated(), $request);
                $result['imported']++;
            } catch (ValidationException $exception) {
                $result['errors'][] = [
                    'row' => $rowNumber,
                    'errors' => $exception->validator->errors()->all(),
                ];
            }
        }

        return $result;
    }

    private function admissionData(array $row): array
    {
        $data = [];
        foreach ([
            'student_number',
            'full_name',
            'full_name_bn',
            'gender',
            'date_of_birth',
            'birth_registration_number',
            'phone',
            'email',
            'address',
            'academic_session_id',
            'class_id',
            'section_id',
            'group_id',
            'shift_id',
            'roll_number',
        ] as $field) {
            $data[$field] = $row[$field] ?? null;
        }

        if (! empty($row['guardian_name'])) {
            $data['guardians'] = [[
                'full_name' => $row['guardian_name'],
                'relationship' => $row['guardian_relationship'] ?? 'guardian',
                'phone' => $row['guardian_phone'] ?? null,
                'email' => $row['guardian_email'] ?? null,
                'is_primary' => true,
            ]];
        } else {
            $data['guardians'] = [];
        }

        return $data;
    }
}
