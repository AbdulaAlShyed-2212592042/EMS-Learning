<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentInstitutionTransfer;
use App\Models\StudentPreviousSchoolRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class StudentInstitutionTransferService
{
    public function create(
        Institution $source,
        User $actor,
        string $studentPublicId,
        array $data,
        Request $request,
    ): StudentInstitutionTransfer {
        return DB::transaction(function () use ($source, $actor, $studentPublicId, $data, $request): StudentInstitutionTransfer {
            $destination = Institution::query()
                ->where('public_id', $data['destination_institution_id'])
                ->where('status', 'active')
                ->firstOrFail();
            if ($destination->id === $source->id) {
                throw ValidationException::withMessages([
                    'destination_institution_id' => ['Choose a different institution.'],
                ]);
            }

            $student = Student::query()
                ->where('institution_id', $source->id)
                ->where('public_id', $studentPublicId)
                ->with(['guardians', 'enrollments.academicSession.academicYear', 'enrollments.academicClass'])
                ->lockForUpdate()
                ->firstOrFail();
            if ($student->status !== 'admitted') {
                throw new ConflictHttpException('Only admitted students can be transferred to another institution.');
            }

            $activeEnrollments = $student->enrollments->where('status', 'active');
            if ($activeEnrollments->count() !== 1) {
                throw new ConflictHttpException('The student must have exactly one active enrollment.');
            }
            if (StudentInstitutionTransfer::query()
                ->where('source_student_id', $student->id)
                ->whereIn('status', ['awaiting_source_approval', 'awaiting_destination_approval'])
                ->exists()) {
                throw new ConflictHttpException('A transfer request is already in progress for this student.');
            }

            $enrollment = $activeEnrollments->first();
            $snapshot = [
                'student' => [
                    'full_name' => $student->full_name,
                    'full_name_bn' => $student->full_name_bn,
                    'gender' => $student->gender,
                    'date_of_birth' => $student->date_of_birth->toDateString(),
                    'phone' => $student->phone,
                    'email' => $student->email,
                    'address' => $student->address,
                ],
                'guardians' => $student->guardians
                    ->map(static fn ($guardian): array => [
                        'full_name' => $guardian->full_name,
                        'phone' => $guardian->phone,
                        'email' => $guardian->email,
                        'relationship' => $guardian->pivot->relationship,
                        'is_primary' => (bool) $guardian->pivot->is_primary,
                    ])
                    ->values()
                    ->all(),
                'source_academic' => [
                    'institution_name' => $source->name,
                    'class_name' => $enrollment->academicClass->name,
                    'academic_session' => $enrollment->academicSession->name,
                    'academic_year' => $enrollment->academicSession->academicYear?->name,
                ],
            ];
            $transfer = StudentInstitutionTransfer::query()->create([
                'public_id' => (string) Str::ulid(),
                'source_institution_id' => $source->id,
                'destination_institution_id' => $destination->id,
                'source_student_id' => $student->id,
                'status' => 'awaiting_source_approval',
                'snapshot' => $snapshot,
                'consentor_name' => trim($data['consentor_name']),
                'consented_at' => $data['consented_at'],
                'request_reason' => trim($data['reason']),
                'consent_attested_by' => $actor->id,
                'requested_by' => $actor->id,
            ]);
            app(AuditLogger::class)->record(
                'student.cross_institution_transfer_requested',
                $actor,
                $source,
                $transfer,
                [
                    'transfer_id' => $transfer->public_id,
                    'destination_institution_id' => $destination->public_id,
                    'consented_at' => $transfer->consented_at->toDateString(),
                    'reason' => $transfer->request_reason,
                ],
                $request,
            );

            return $transfer->load(['sourceInstitution', 'destinationInstitution', 'sourceStudent']);
        });
    }

    public function sourceApprove(
        Institution $source,
        User $actor,
        string $transferPublicId,
        Request $request,
    ): StudentInstitutionTransfer {
        return DB::transaction(function () use ($source, $actor, $transferPublicId, $request): StudentInstitutionTransfer {
            $transfer = StudentInstitutionTransfer::query()
                ->where('source_institution_id', $source->id)
                ->where('public_id', $transferPublicId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($transfer->status !== 'awaiting_source_approval') {
                throw new ConflictHttpException('This transfer is not awaiting source approval.');
            }

            $student = Student::query()
                ->where('institution_id', $source->id)
                ->whereKey($transfer->source_student_id)
                ->lockForUpdate()
                ->firstOrFail();
            $activeEnrollmentCount = StudentEnrollment::query()
                ->where('institution_id', $source->id)
                ->where('student_id', $student->id)
                ->where('status', 'active')
                ->count();
            if ($student->status !== 'admitted' || $activeEnrollmentCount !== 1) {
                throw new ConflictHttpException('The source student no longer has one active enrollment.');
            }

            $transfer->forceFill([
                'status' => 'awaiting_destination_approval',
                'source_approved_by' => $actor->id,
                'source_approved_at' => now(),
            ])->save();
            app(AuditLogger::class)->record(
                'student.cross_institution_transfer_source_approved',
                $actor,
                $source,
                $transfer,
                ['transfer_id' => $transfer->public_id],
                $request,
            );

            return $transfer->load(['sourceInstitution', 'destinationInstitution', 'sourceStudent']);
        });
    }

    public function decide(
        Institution $destination,
        User $actor,
        string $transferPublicId,
        array $data,
        Request $request,
        StudentAdmissionService $admissions,
    ): StudentInstitutionTransfer {
        return DB::transaction(function () use (
            $destination,
            $actor,
            $transferPublicId,
            $data,
            $request,
            $admissions,
        ): StudentInstitutionTransfer {
            $transfer = StudentInstitutionTransfer::query()
                ->where('destination_institution_id', $destination->id)
                ->where('public_id', $transferPublicId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($transfer->status !== 'awaiting_destination_approval') {
                throw new ConflictHttpException('This transfer is not awaiting destination approval.');
            }

            if ($data['decision'] === 'reject') {
                $transfer->forceFill([
                    'status' => 'rejected',
                    'destination_decided_by' => $actor->id,
                    'destination_decided_at' => now(),
                    'decision_reason' => trim($data['reason']),
                ])->save();
                app(AuditLogger::class)->record(
                    'student.cross_institution_transfer_rejected',
                    $actor,
                    $destination,
                    $transfer,
                    ['transfer_id' => $transfer->public_id, 'reason' => $transfer->decision_reason],
                    $request,
                );

                return $transfer->load(['sourceInstitution', 'destinationInstitution', 'sourceStudent']);
            }

            $source = Institution::query()->findOrFail($transfer->source_institution_id);
            $sourceStudent = Student::query()
                ->where('institution_id', $source->id)
                ->whereKey($transfer->source_student_id)
                ->lockForUpdate()
                ->firstOrFail();
            $activeEnrollmentCount = StudentEnrollment::query()
                ->where('institution_id', $source->id)
                ->where('student_id', $sourceStudent->id)
                ->where('status', 'active')
                ->count();
            if ($sourceStudent->status !== 'admitted' || $activeEnrollmentCount !== 1) {
                throw new ConflictHttpException('The source student no longer has one active enrollment.');
            }

            $studentData = [
                ...$transfer->snapshot['student'],
                'guardians' => $transfer->snapshot['guardians'],
                'academic_session_id' => $data['academic_session_id'],
                'class_id' => $data['class_id'],
                'section_id' => $data['section_id'] ?? null,
                'group_id' => $data['group_id'] ?? null,
                'shift_id' => $data['shift_id'] ?? null,
                'roll_number' => trim($data['roll_number']),
            ];
            $destinationStudent = $admissions->admit($destination, $actor, $studentData, $request);
            $destinationStudent = $admissions->approve(
                $destination,
                $destinationStudent->public_id,
                $actor,
                $request,
            );

            $academic = $transfer->snapshot['source_academic'];
            StudentPreviousSchoolRecord::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $destination->id,
                'student_id' => $destinationStudent->id,
                'institution_name' => $academic['institution_name'],
                'class_name' => $academic['class_name'],
                'academic_year' => $academic['academic_year'],
                'recorded_by' => $actor->id,
            ]);

            $admissions->withdraw(
                $source,
                $sourceStudent->public_id,
                $actor,
                [
                    'reason' => trim($data['reason']),
                    'effective_date' => now()->toDateString(),
                ],
                $request,
            );
            $transfer->forceFill([
                'status' => 'accepted',
                'destination_student_id' => $destinationStudent->id,
                'destination_decided_by' => $actor->id,
                'destination_decided_at' => now(),
                'decision_reason' => trim($data['reason']),
            ])->save();
            app(AuditLogger::class)->record(
                'student.cross_institution_transfer_accepted',
                $actor,
                $destination,
                $transfer,
                [
                    'transfer_id' => $transfer->public_id,
                    'source_institution_id' => $source->public_id,
                    'destination_student_id' => $destinationStudent->public_id,
                ],
                $request,
            );

            return $transfer->load(['sourceInstitution', 'destinationInstitution', 'sourceStudent', 'destinationStudent']);
        });
    }

    public function list(Institution $institution): array
    {
        $paginator = StudentInstitutionTransfer::query()
            ->with(['sourceInstitution:id,public_id,name', 'destinationInstitution:id,public_id,name', 'destinationStudent:id,public_id'])
            ->where(static function (Builder $query) use ($institution): void {
                $query->where('source_institution_id', $institution->id)
                    ->orWhere(static function (Builder $incoming) use ($institution): void {
                        $incoming->where('destination_institution_id', $institution->id)
                            ->where('status', '<>', 'awaiting_source_approval');
                    });
            })
            ->orderByDesc('created_at')
            ->paginate(25);

        return [
            'data' => $paginator->getCollection()
                ->map(fn (StudentInstitutionTransfer $transfer): array => $this->summary($transfer, $institution))
                ->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    private function summary(StudentInstitutionTransfer $transfer, Institution $viewer): array
    {
        $isSource = $transfer->source_institution_id === $viewer->id;

        return [
            'id' => $transfer->public_id,
            'status' => $transfer->status,
            'direction' => $isSource ? 'outgoing' : 'incoming',
            'source_institution' => $transfer->sourceInstitution->name,
            'destination_institution' => $transfer->destinationInstitution->name,
            'consentor_name' => $transfer->consentor_name,
            'consented_at' => $transfer->consented_at->toDateString(),
            'request_reason' => $transfer->request_reason,
            'source_approved_at' => $transfer->source_approved_at?->toIso8601String(),
            'destination_decided_at' => $transfer->destination_decided_at?->toIso8601String(),
            'decision_reason' => $transfer->decision_reason,
            'destination_student_id' => $transfer->destinationStudent?->public_id,
            'snapshot' => $isSource || $transfer->status !== 'awaiting_source_approval'
                ? $transfer->snapshot
                : null,
        ];
    }
}
