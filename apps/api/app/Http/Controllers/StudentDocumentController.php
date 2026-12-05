<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadStudentDocumentRequest;
use App\Http\Requests\UploadStudentPhotoRequest;
use App\Models\Institution;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class StudentDocumentController
{
    public function index(Request $request, string $student): JsonResponse
    {
        $record = $this->findStudent($request, $student);
        $documents = StudentDocument::query()
            ->where('institution_id', $record->institution_id)
            ->where('student_id', $record->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => $documents->map(fn (StudentDocument $document): array => $this->summary($record, $document))
                ->values(),
        ]);
    }

    public function storeDocument(
        UploadStudentDocumentRequest $request,
        string $student,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $record = $this->findStudent($request, $student);
        $file = $request->file('document');
        $path = $file->store(
            'students/'.$this->institution($request)->public_id.'/'.$record->public_id.'/documents',
            'private',
        );

        try {
            $document = DB::transaction(function () use ($request, $record, $file, $path, $auditLogger): StudentDocument {
                $document = StudentDocument::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $record->institution_id,
                    'student_id' => $record->id,
                    'category' => $request->validated('category'),
                    'original_name' => $this->safeOriginalName($file->getClientOriginalName()),
                    'storage_path' => $path,
                    'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                    'byte_size' => $file->getSize(),
                    'uploaded_by' => $request->user()->id,
                ]);
                $auditLogger->record(
                    'student.document_uploaded',
                    $request->user(),
                    $this->institution($request),
                    $document,
                    ['student_id' => $record->public_id, 'category' => $document->category],
                    $request,
                );

                return $document;
            });
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($path);
            throw $exception;
        }

        return response()->json(['data' => $this->summary($record, $document)], 201);
    }

    public function download(Request $request, string $student, string $document)
    {
        $record = $this->findStudent($request, $student);
        $documentRecord = StudentDocument::query()
            ->where('institution_id', $record->institution_id)
            ->where('student_id', $record->id)
            ->where('public_id', $document)
            ->firstOrFail();

        return Storage::disk('private')->download(
            $documentRecord->storage_path,
            $documentRecord->original_name,
            [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function storePhoto(
        UploadStudentPhotoRequest $request,
        string $student,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $record = $this->findStudent($request, $student);
        $file = $request->file('photo');
        $path = $file->store(
            'students/'.$this->institution($request)->public_id.'/'.$record->public_id.'/photos',
            'private',
        );
        $previousPath = $record->photo_path;

        try {
            DB::transaction(function () use ($record, $path, $request, $auditLogger): void {
                $record->forceFill(['photo_path' => $path])->save();
                $auditLogger->record(
                    'student.photo_uploaded',
                    $request->user(),
                    $this->institution($request),
                    $record,
                    [],
                    $request,
                );
            });
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($path);
            throw $exception;
        }

        if ($previousPath !== null) {
            Storage::disk('private')->delete($previousPath);
        }

        return response()->json([
            'data' => [
                'photo_available' => true,
                'photo_url' => '/api/v1/students/'.$record->public_id.'/photo',
            ],
        ]);
    }

    public function photo(Request $request, string $student): BinaryFileResponse
    {
        $record = $this->findStudent($request, $student);
        if ($record->photo_path === null) {
            throw (new ModelNotFoundException())->setModel(Student::class, [$student]);
        }

        $response = response()->file(Storage::disk('private')->path($record->photo_path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    private function findStudent(Request $request, string $publicId): Student
    {
        return Student::query()
            ->where('institution_id', $this->institution($request)->id)
            ->where('public_id', $publicId)
            ->firstOrFail();
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }

    private function summary(Student $student, StudentDocument $document): array
    {
        return [
            'id' => $document->public_id,
            'category' => $document->category,
            'original_name' => $document->original_name,
            'mime_type' => $document->mime_type,
            'byte_size' => $document->byte_size,
            'uploaded_at' => $document->created_at?->toIso8601String(),
            'download_url' => '/api/v1/students/'.$student->public_id.'/documents/'
                .$document->public_id.'/download',
        ];
    }

    private function safeOriginalName(string $name): string
    {
        return Str::limit(basename(str_replace('\\', '/', $name)), 255, '');
    }
}
