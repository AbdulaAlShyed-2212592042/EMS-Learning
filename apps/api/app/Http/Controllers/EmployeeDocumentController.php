<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadEmployeeDocumentRequest;
use App\Http\Requests\UploadEmployeePhotoRequest;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\Institution;
use App\Services\AuditLogger;
use App\Services\EmployeeManagementService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class EmployeeDocumentController
{
    public function index(
        Request $request,
        string $employee,
        EmployeeManagementService $management,
    ): JsonResponse {
        $record = $management->findEmployee($this->institution($request), $employee);
        $documents = EmployeeDocument::query()
            ->where('institution_id', $record->institution_id)
            ->where('employee_id', $record->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => $documents->map(fn (EmployeeDocument $document): array => $this->summary($record, $document))
                ->values(),
        ]);
    }

    public function storeDocument(
        UploadEmployeeDocumentRequest $request,
        string $employee,
        EmployeeManagementService $management,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $record = $management->findEmployee($institution, $employee);
        $file = $request->file('document');
        $path = $file->store(
            'employees/'.$institution->public_id.'/'.$record->public_id.'/documents',
            'private',
        );
        if ($path === false) {
            throw new \RuntimeException('The employee document could not be stored.');
        }

        try {
            $document = DB::transaction(function () use ($request, $institution, $record, $file, $path, $auditLogger): EmployeeDocument {
                $document = EmployeeDocument::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'employee_id' => $record->id,
                    'category' => $request->validated('category'),
                    'original_name' => $this->safeOriginalName($file->getClientOriginalName()),
                    'storage_path' => $path,
                    'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                    'byte_size' => $file->getSize(),
                    'uploaded_by' => $request->user()->id,
                ]);
                $auditLogger->record(
                    'employee.document_uploaded',
                    $request->user(),
                    $institution,
                    $document,
                    ['employee_id' => $record->public_id, 'category' => $document->category],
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

    public function download(
        Request $request,
        string $employee,
        string $document,
        EmployeeManagementService $management,
    ) {
        $record = $management->findEmployee($this->institution($request), $employee);
        $documentRecord = EmployeeDocument::query()
            ->where('institution_id', $record->institution_id)
            ->where('employee_id', $record->id)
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
        UploadEmployeePhotoRequest $request,
        string $employee,
        EmployeeManagementService $management,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $institution = $this->institution($request);
        $record = $management->findEmployee($institution, $employee);
        $file = $request->file('photo');
        $path = $file->store(
            'employees/'.$institution->public_id.'/'.$record->public_id.'/photos',
            'private',
        );
        if ($path === false) {
            throw new \RuntimeException('The employee photograph could not be stored.');
        }
        $previousPath = $record->photo_path;

        try {
            DB::transaction(function () use ($record, $path, $request, $institution, $auditLogger): void {
                $record->forceFill(['photo_path' => $path])->save();
                $auditLogger->record(
                    'employee.photo_uploaded',
                    $request->user(),
                    $institution,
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
                'photo_url' => '/api/v1/employees/'.$record->public_id.'/photo',
            ],
        ]);
    }

    public function photo(
        Request $request,
        string $employee,
        EmployeeManagementService $management,
    ): BinaryFileResponse {
        $record = $management->findEmployee($this->institution($request), $employee);
        if ($record->photo_path === null) {
            throw (new ModelNotFoundException())->setModel(Employee::class, [$employee]);
        }

        $response = response()->file(Storage::disk('private')->path($record->photo_path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    private function summary(Employee $employee, EmployeeDocument $document): array
    {
        return [
            'id' => $document->public_id,
            'category' => $document->category,
            'original_name' => $document->original_name,
            'mime_type' => $document->mime_type,
            'byte_size' => $document->byte_size,
            'uploaded_at' => $document->created_at?->toIso8601String(),
            'download_url' => '/api/v1/employees/'.$employee->public_id
                .'/documents/'.$document->public_id.'/download',
        ];
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }

    private function safeOriginalName(string $name): string
    {
        return Str::limit(basename(str_replace('\\', '/', $name)), 255, '');
    }
}
