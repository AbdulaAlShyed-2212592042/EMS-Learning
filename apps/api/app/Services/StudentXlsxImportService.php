<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\User;
use App\Support\StudentAdmissionRules;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

final class StudentXlsxImportService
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
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($file->getRealPath());
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages([
                'file' => ['The uploaded XLSX file could not be opened.'],
            ]);
        }

        try {
            $worksheet = $spreadsheet->getActiveSheet();
            $highestRow = min($worksheet->getHighestDataRow(), self::MAX_ROWS + 1);
            $highestColumn = $worksheet->getHighestDataColumn();
            $headers = [];
            for ($column = 'A'; $column <= $highestColumn; $column++) {
                $headers[] = trim((string) $worksheet->getCell($column.'1')->getFormattedValue());
            }
            $headers = array_values(array_filter($headers, static fn (string $header): bool => $header !== ''));
            if ($headers === []) {
                throw ValidationException::withMessages(['file' => ['The XLSX file must contain a header row.']]);
            }
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]) ?? $headers[0];
            if (count($headers) !== count(array_unique($headers))) {
                throw ValidationException::withMessages(['file' => ['XLSX column names must be unique.']]);
            }
            $missing = array_values(array_diff(self::REQUIRED_HEADERS, $headers));
            if ($missing !== []) {
                throw ValidationException::withMessages([
                    'file' => ['Required XLSX columns are missing: '.implode(', ', $missing).'.'],
                ]);
            }

            $result = ['imported' => 0, 'errors' => []];
            for ($rowNumber = 2; $rowNumber <= $highestRow; $rowNumber++) {
                $columns = [];
                foreach (array_keys($headers) as $index) {
                    $column = chr(ord('A') + $index);
                    $value = $worksheet->getCell($column.$rowNumber)->getFormattedValue();
                    $columns[] = trim((string) $value) === '' ? null : trim((string) $value);
                }
                if (count(array_filter($columns, static fn ($value): bool => $value !== null && $value !== '')) === 0) {
                    continue;
                }
                $row = array_combine($headers, $columns);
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
            if ($worksheet->getHighestDataRow() > self::MAX_ROWS + 1) {
                $result['errors'][] = [
                    'row' => self::MAX_ROWS + 2,
                    'errors' => ['The file exceeds the maximum of '.self::MAX_ROWS.' student rows.'],
                ];
            }
            return $result;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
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
