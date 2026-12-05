<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class PlatformInstitutionController
{
    public function index(): JsonResponse
    {
        $institutions = Institution::query()
            ->with('creator:id,public_id,name,email')
            ->orderByDesc('created_at')
            ->paginate(50);

        return response()->json([
            'data' => $institutions->getCollection()->map(static fn (Institution $institution): array => [
                'id' => $institution->public_id,
                'name' => $institution->name,
                'type' => $institution->institution_type,
                'status' => $institution->status,
                'submitted_at' => $institution->created_at->toIso8601String(),
                'created_by' => [
                    'id' => $institution->creator->public_id,
                    'name' => $institution->creator->name,
                    'email' => $institution->creator->email,
                ],
            ])->values(),
            'meta' => [
                'current_page' => $institutions->currentPage(),
                'last_page' => $institutions->lastPage(),
                'total' => $institutions->total(),
            ],
        ]);
    }

    public function approve(
        Institution $institution,
        Request $request,
        AuditLogger $auditLogger,
    ): JsonResponse {
        DB::transaction(function () use ($institution, $request, $auditLogger): void {
            $locked = Institution::query()->lockForUpdate()->findOrFail($institution->id);
            if ($locked->status !== 'pending') {
                throw new ConflictHttpException('Only pending institutions can be approved.');
            }

            $locked->forceFill([
                'status' => 'active',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ])->save();
            $auditLogger->record(
                'institution.approved',
                $request->user(),
                $locked,
                $locked,
                [],
                $request,
            );
        });

        $institution->refresh();

        return response()->json([
            'data' => [
                'id' => $institution->public_id,
                'status' => $institution->status,
                'approved_at' => $institution->approved_at?->toIso8601String(),
            ],
        ]);
    }
}
