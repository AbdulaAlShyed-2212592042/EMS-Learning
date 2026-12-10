<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Models\StudentCertificateTemplate;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class StudentCertificateService
{
    public function __construct(private readonly AuditLogger $auditLogger)
    {
    }

    public function students(Institution $institution): array
    {
        return Student::query()->where('institution_id', $institution->id)
            ->whereIn('status', ['admitted', 'withdrawn'])
            ->orderBy('full_name')->get(['public_id', 'student_number', 'full_name', 'full_name_bn', 'status'])
            ->map(fn (Student $student): array => [
                'public_id' => $student->public_id,
                'student_number' => $student->student_number,
                'full_name' => $student->full_name,
                'full_name_bn' => $student->full_name_bn,
                'status' => $student->status,
            ])->all();
    }

    public function templates(Institution $institution): array
    {
        return StudentCertificateTemplate::query()->where('institution_id', $institution->id)
            ->orderBy('name')->get()->map(fn (StudentCertificateTemplate $template): array => $this->templateSummary($template, true))->all();
    }

    public function createTemplate(Institution $institution, User $actor, array $data, Request $request): array
    {
        try {
            return DB::transaction(function () use ($institution, $actor, $data, $request): array {
                $this->assertUniqueTemplateName($institution, $data['name']);
                $template = StudentCertificateTemplate::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'certificate_type' => $data['certificate_type'],
                    'name' => trim($data['name']),
                    'content' => trim($data['content']),
                    'status' => $data['status'] ?? 'active',
                ]);
                $this->auditLogger->record('certificate.template.created', $actor, $institution, $template, [
                    'certificate_type' => $template->certificate_type,
                    'status' => $template->status,
                ], $request);

                return $this->templateSummary($template, true);
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new ConflictHttpException('A certificate template with this name already exists.', $exception);
            }
            throw $exception;
        }
    }

    public function updateTemplate(Institution $institution, User $actor, string $publicId, array $data, Request $request): array
    {
        try {
            return DB::transaction(function () use ($institution, $actor, $publicId, $data, $request): array {
                $template = StudentCertificateTemplate::query()->where('institution_id', $institution->id)
                    ->where('public_id', $publicId)->lockForUpdate()->first();
                if ($template === null) {
                    throw new NotFoundHttpException('Certificate template not found.');
                }
                if (isset($data['name'])) {
                    $this->assertUniqueTemplateName($institution, $data['name'], $template->id);
                    $template->name = trim($data['name']);
                }
                foreach (['certificate_type', 'content', 'status'] as $field) {
                    if (array_key_exists($field, $data)) {
                        $template->{$field} = $field === 'content' ? trim($data[$field]) : $data[$field];
                    }
                }
                $template->save();
                $this->auditLogger->record('certificate.template.updated', $actor, $institution, $template, [
                    'certificate_type' => $template->certificate_type,
                    'status' => $template->status,
                ], $request);

                return $this->templateSummary($template, true);
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new ConflictHttpException('A certificate template with this name already exists.', $exception);
            }
            throw $exception;
        }
    }

    public function certificates(Institution $institution): array
    {
        return StudentCertificate::query()->with('student:id,public_id,full_name,student_number')
            ->where('institution_id', $institution->id)->orderByDesc('issued_on')->orderByDesc('id')
            ->get()->map(fn (StudentCertificate $certificate): array => $this->certificateSummary($certificate))->all();
    }

    public function issue(Institution $institution, User $actor, array $data, Request $request): array
    {
        try {
            return DB::transaction(function () use ($institution, $actor, $data, $request): array {
                $student = Student::query()->where('institution_id', $institution->id)
                    ->where('public_id', $data['student_public_id'])->lockForUpdate()->first();
                if ($student === null) {
                    throw new NotFoundHttpException('Student not found.');
                }
                if (! in_array($student->status, ['admitted', 'withdrawn'], true)) {
                    throw ValidationException::withMessages([
                        'student_public_id' => 'Only admitted or withdrawn students can receive certificates.',
                    ]);
                }
                $template = StudentCertificateTemplate::query()->where('institution_id', $institution->id)
                    ->where('public_id', $data['template_public_id'])->lockForUpdate()->first();
                if ($template === null) {
                    throw new NotFoundHttpException('Certificate template not found.');
                }
                if ($template->status !== 'active') {
                    throw ValidationException::withMessages(['template_public_id' => 'An active certificate template is required.']);
                }
                $number = trim($data['certificate_number']);
                if (StudentCertificate::query()->where('institution_id', $institution->id)
                    ->whereRaw('lower(certificate_number) = ?', [mb_strtolower($number)])->exists()) {
                    throw new ConflictHttpException('This certificate number is already in use.');
                }
                $issuedOn = $data['issued_on'];
                $content = $this->renderContent($template->content, $student, $number, $issuedOn, $data['custom_text'] ?? '');
                $snapshot = [
                    'institution_name' => $institution->name,
                    'institution_address' => $institution->address,
                    'student_name' => $student->full_name,
                    'student_name_bn' => $student->full_name_bn,
                    'student_number' => $student->student_number,
                    'certificate_number' => $number,
                    'certificate_type' => $template->certificate_type,
                    'template_name' => $template->name,
                    'issued_on' => $issuedOn,
                    'content' => $content,
                ];
                $certificate = StudentCertificate::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'student_id' => $student->id,
                    'template_id' => $template->id,
                    'certificate_number' => $number,
                    'certificate_type' => $template->certificate_type,
                    'issued_on' => $issuedOn,
                    'snapshot' => $snapshot,
                    'status' => 'issued',
                ]);
                $this->auditLogger->record('certificate.issued', $actor, $institution, $certificate, [
                    'certificate_number' => $number,
                    'certificate_type' => $template->certificate_type,
                    'student_public_id' => $student->public_id,
                    'template_public_id' => $template->public_id,
                ], $request);

                return $this->certificateSummary($certificate->load('student:id,public_id,full_name,student_number'));
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new ConflictHttpException('This certificate number is already in use.', $exception);
            }
            throw $exception;
        }
    }

    public function revoke(
        Institution $institution,
        User $actor,
        string $publicId,
        string $reason,
        Request $request,
    ): array {
        return DB::transaction(function () use ($institution, $actor, $publicId, $reason, $request): array {
            $certificate = StudentCertificate::query()->where('institution_id', $institution->id)
                ->where('public_id', $publicId)->lockForUpdate()->first();
            if ($certificate === null) {
                throw new NotFoundHttpException('Certificate not found.');
            }
            if ($certificate->status !== 'issued') {
                throw new ConflictHttpException('Only an issued certificate can be revoked.');
            }
            $certificate->status = 'revoked';
            $certificate->revoked_at = now();
            $certificate->revocation_reason = trim($reason);
            $certificate->save();
            $this->auditLogger->record('certificate.revoked', $actor, $institution, $certificate, [
                'certificate_number' => $certificate->certificate_number,
                'reason' => $certificate->revocation_reason,
            ], $request);

            return $this->certificateSummary($certificate->load('student:id,public_id,full_name,student_number'));
        });
    }

    public function certificateForPrint(Institution $institution, string $publicId, User $actor, Request $request): array
    {
        $certificate = StudentCertificate::query()->where('institution_id', $institution->id)
            ->where('public_id', $publicId)->first();
        if ($certificate === null) {
            throw new NotFoundHttpException('Certificate not found.');
        }
        $this->auditLogger->record('certificate.printed', $actor, $institution, $certificate, [
            'certificate_number' => $certificate->certificate_number,
            'status' => $certificate->status,
        ], $request);

        return [
            'public_id' => $certificate->public_id,
            'status' => $certificate->status,
            'snapshot' => $certificate->snapshot,
            'revocation_reason' => $certificate->revocation_reason,
        ];
    }

    private function renderContent(string $content, Student $student, string $number, string $issuedOn, string $customText): string
    {
        return strtr($content, [
            '{{student_name}}' => $student->full_name,
            '{{student_name_bn}}' => $student->full_name_bn ?? '',
            '{{student_number}}' => $student->student_number,
            '{{certificate_number}}' => $number,
            '{{issue_date}}' => $issuedOn,
            '{{custom_text}}' => trim($customText),
        ]);
    }

    private function assertUniqueTemplateName(Institution $institution, string $name, ?int $exceptId = null): void
    {
        $query = StudentCertificateTemplate::query()->where('institution_id', $institution->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))]);
        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }
        if ($query->exists()) {
            throw new ConflictHttpException('A certificate template with this name already exists.');
        }
    }

    private function templateSummary(StudentCertificateTemplate $template, bool $includeContent): array
    {
        $summary = [
            'public_id' => $template->public_id,
            'certificate_type' => $template->certificate_type,
            'name' => $template->name,
            'status' => $template->status,
        ];
        if ($includeContent) {
            $summary['content'] = $template->content;
        }

        return $summary;
    }

    private function certificateSummary(StudentCertificate $certificate): array
    {
        return [
            'public_id' => $certificate->public_id,
            'certificate_number' => $certificate->certificate_number,
            'certificate_type' => $certificate->certificate_type,
            'issued_on' => $certificate->issued_on->toDateString(),
            'status' => $certificate->status,
            'revoked_at' => $certificate->revoked_at?->toIso8601String(),
            'revocation_reason' => $certificate->revocation_reason,
            'student' => [
                'public_id' => $certificate->student->public_id,
                'student_number' => $certificate->student->student_number,
                'full_name' => $certificate->student->full_name,
            ],
            'snapshot' => $certificate->snapshot,
        ];
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23505';
    }
}
