<?php

namespace App\Http\Controllers;

use App\Models\AcademicCalendarHoliday;
use App\Models\AcademicYear;
use App\Models\Institution;
use App\Models\InstitutionBranch;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class InstitutionBranchCalendarController
{
    public function index(Request $request): JsonResponse
    {
        $institution = $this->institution($request);
        $branches = InstitutionBranch::query()
            ->where('institution_id', $institution->id)
            ->orderBy('name')
            ->get()
            ->map(static fn (InstitutionBranch $branch): array => [
                'id' => $branch->public_id,
                'name' => $branch->name,
                'code' => $branch->code,
                'address' => $branch->address,
                'phone' => $branch->phone,
                'email' => $branch->email,
                'status' => $branch->status,
            ])
            ->values();

        $holidays = AcademicCalendarHoliday::query()
            ->where('institution_id', $institution->id)
            ->with('academicYear:id,public_id,name')
            ->orderBy('starts_on')
            ->get()
            ->map(static fn (AcademicCalendarHoliday $holiday): array => [
                'id' => $holiday->public_id,
                'title' => $holiday->title,
                'title_bn' => $holiday->title_bn,
                'starts_on' => $holiday->starts_on->toDateString(),
                'ends_on' => $holiday->ends_on->toDateString(),
                'category' => $holiday->category,
                'status' => $holiday->status,
                'academic_year' => $holiday->academicYear ? [
                    'id' => $holiday->academicYear->public_id,
                    'name' => $holiday->academicYear->name,
                ] : null,
            ])
            ->values();

        return response()->json(['data' => [
            'branches' => $branches,
            'holidays' => $holidays,
        ]]);
    }

    public function storeBranch(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'nullable', 'string', 'max:40',
                Rule::unique('institution_branches', 'code')->where('institution_id', $institution->id),
            ],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
        ]);

        $branch = DB::transaction(function () use ($institution, $request, $auditLogger, $data): InstitutionBranch {
            if (InstitutionBranch::query()
                ->where('institution_id', $institution->id)
                ->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['name']))])
                ->exists()) {
                throw new ConflictHttpException('A branch with this name already exists.');
            }
            $branch = InstitutionBranch::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'name' => trim($data['name']),
                'code' => isset($data['code']) ? mb_strtoupper(trim($data['code'])) : null,
                'address' => isset($data['address']) ? trim($data['address']) : null,
                'phone' => isset($data['phone']) ? trim($data['phone']) : null,
                'email' => isset($data['email']) ? mb_strtolower(trim($data['email'])) : null,
                'status' => 'active',
            ]);
            $auditLogger->record('institution.branch.created', $request->user(), $institution, $branch, [
                'name' => $branch->name,
                'code' => $branch->code,
            ], $request);
            return $branch;
        });

        return response()->json(['data' => [
            'id' => $branch->public_id,
            'name' => $branch->name,
            'code' => $branch->code,
            'address' => $branch->address,
            'phone' => $branch->phone,
            'email' => $branch->email,
            'status' => $branch->status,
        ]], 201);
    }

    public function storeHoliday(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'academic_year_public_id' => ['nullable', 'string', 'size:26'],
            'title' => ['required', 'string', 'max:180'],
            'title_bn' => ['nullable', 'string', 'max:180'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'category' => ['required', 'in:holiday,event,exam,break,other'],
            'status' => ['sometimes', 'in:draft,published,cancelled'],
        ]);

        $holiday = DB::transaction(function () use ($institution, $request, $auditLogger, $data): AcademicCalendarHoliday {
            $academicYear = null;
            if (! empty($data['academic_year_public_id'])) {
                $academicYear = AcademicYear::query()
                    ->where('institution_id', $institution->id)
                    ->where('public_id', $data['academic_year_public_id'])
                    ->first();
                if ($academicYear === null) {
                    throw new NotFoundHttpException('Academic year not found.');
                }
            }

            $holiday = AcademicCalendarHoliday::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'academic_year_id' => $academicYear?->id,
                'title' => trim($data['title']),
                'title_bn' => isset($data['title_bn']) ? trim($data['title_bn']) : null,
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
                'category' => $data['category'],
                'status' => $data['status'] ?? 'published',
            ]);
            $auditLogger->record('academic.calendar_entry.created', $request->user(), $institution, $holiday, [
                'title' => $holiday->title,
                'starts_on' => $holiday->starts_on->toDateString(),
                'ends_on' => $holiday->ends_on->toDateString(),
                'category' => $holiday->category,
            ], $request);
            return $holiday;
        });

        return response()->json(['data' => [
            'id' => $holiday->public_id,
            'title' => $holiday->title,
            'title_bn' => $holiday->title_bn,
            'starts_on' => $holiday->starts_on->toDateString(),
            'ends_on' => $holiday->ends_on->toDateString(),
            'category' => $holiday->category,
            'status' => $holiday->status,
        ]], 201);
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
