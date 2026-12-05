<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class AuditLogger
{
    public function record(
        string $action,
        ?User $actor,
        ?Institution $institution,
        Model $subject,
        array $context,
        Request $request,
    ): void {
        AuditEvent::query()->create([
            'institution_id' => $institution?->id,
            'user_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject::class,
            'subject_id' => (string) $subject->getKey(),
            'context' => $context,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit($request->userAgent() ?? '', 1000, ''),
        ]);
    }
}
