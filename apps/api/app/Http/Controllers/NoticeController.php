<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\Membership;
use App\Models\Notice;
use App\Models\NoticeDelivery;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class NoticeController
{
    public function index(Request $request): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'status' => ['nullable', 'in:draft,published,archived'],
            'audience' => ['nullable', 'in:all,students,parents,teachers,employees,staff'],
            'search' => ['nullable', 'string', 'max:160'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $query = Notice::query()->where('institution_id', $institution->id);
        if (! empty($data['status'])) $query->where('status', $data['status']);
        if (! empty($data['audience'])) $query->where('audience', $data['audience']);
        if (! empty($data['search'])) $query->where(function ($query) use ($data): void {
            $query->where('title', 'ilike', '%'.$data['search'].'%')
                ->orWhere('body', 'ilike', '%'.$data['search'].'%');
        });
        $page = $query->orderByRaw("CASE WHEN status = 'published' THEN 0 ELSE 1 END")
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->paginate((int) ($data['per_page'] ?? 25))
            ->withQueryString();

        return response()->json([
            'data' => $page->getCollection()->map(fn (Notice $notice): array => $this->summary($notice))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function feed(Request $request): JsonResponse
    {
        $institution = $this->institution($request);
        $membership = $request->attributes->get('currentMembership');
        $roleSlugs = $membership->roles()->pluck('slug');
        $audiences = ['all'];
        if ($roleSlugs->contains('student')) $audiences[] = 'students';
        if ($roleSlugs->contains('parent')) $audiences[] = 'parents';
        if ($roleSlugs->contains('teacher')) $audiences[] = 'teachers';
        if ($roleSlugs->contains('accountant') || $roleSlugs->contains('institution_admin')) $audiences[] = 'employees';
        if (! $roleSlugs->contains('student') && ! $roleSlugs->contains('parent')) $audiences[] = 'staff';

        $notices = Notice::query()
            ->where('institution_id', $institution->id)
            ->where('status', 'published')
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->whereIn('audience', $audiences)
            ->orderByRaw("CASE WHEN priority = 'emergency' THEN 0 WHEN priority = 'important' THEN 1 ELSE 2 END")
            ->orderByDesc('published_at')
            ->limit(100)
            ->get();

        $noticeIds = $notices->pluck('id');
        $deliveries = NoticeDelivery::query()
            ->where('institution_id', $institution->id)
            ->where('membership_id', $membership->id)
            ->whereIn('notice_id', $noticeIds)
            ->get()
            ->keyBy('notice_id');

        return response()->json([
            'data' => $notices->map(fn (Notice $notice): array => [
                ...$this->summary($notice),
                'read_at' => $deliveries->get($notice->id)?->read_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function show(Request $request, string $notice): JsonResponse
    {
        $institution = $this->institution($request);
        $record = Notice::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $notice)
            ->first();
        if ($record === null) throw new NotFoundHttpException('Notice not found.');
        return response()->json(['data' => $this->summary($record)]);
    }

    public function markRead(Request $request, string $notice): JsonResponse
    {
        $institution = $this->institution($request);
        $record = Notice::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $notice)
            ->where('status', 'published')
            ->first();
        if ($record === null) throw new NotFoundHttpException('Notice not found.');
        $membership = $request->attributes->get('currentMembership');
        $delivery = NoticeDelivery::query()->updateOrCreate(
            [
                'institution_id' => $institution->id,
                'notice_id' => $record->id,
                'membership_id' => $membership->id,
            ],
            [
                'public_id' => (string) Str::ulid(),
                'read_at' => now(),
            ],
        );
        return response()->json(['data' => [
            'notice_id' => $record->public_id,
            'read_at' => $delivery->read_at?->toIso8601String(),
        ]]);
    }

    public function store(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:10000'],
            'audience' => ['required', 'in:all,students,parents,teachers,employees,staff'],
            'priority' => ['sometimes', 'in:normal,important,emergency'],
            'status' => ['sometimes', 'in:draft,published,archived'],
            'expires_at' => ['nullable', 'date'],
        ]);
        if (isset($data['expires_at']) && $data['expires_at'] <= now()->toIso8601String()) {
            throw ValidationException::withMessages(['expires_at' => 'Expiry must be in the future.']);
        }
        $notice = DB::transaction(function () use ($institution, $request, $auditLogger, $data): Notice {
            $status = $data['status'] ?? 'draft';
            $notice = Notice::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'title' => trim($data['title']),
                'body' => trim($data['body']),
                'audience' => $data['audience'],
                'priority' => $data['priority'] ?? 'normal',
                'status' => $status,
                'published_at' => $status === 'published' ? now() : null,
                'expires_at' => $data['expires_at'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            $auditLogger->record(
                'notice.created',
                $request->user(),
                $institution,
                $notice,
                ['title' => $notice->title, 'status' => $notice->status, 'audience' => $notice->audience],
                $request,
            );
            return $notice;
        });
        return response()->json(['data' => $this->summary($notice)], 201);
    }

    public function update(string $notice, Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $institution = $this->institution($request);
        $record = Notice::query()
            ->where('institution_id', $institution->id)
            ->where('public_id', $notice)
            ->first();
        if ($record === null) throw new NotFoundHttpException('Notice not found.');
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'body' => ['sometimes', 'required', 'string', 'max:10000'],
            'audience' => ['sometimes', 'in:all,students,parents,teachers,employees,staff'],
            'priority' => ['sometimes', 'in:normal,important,emergency'],
            'status' => ['sometimes', 'in:draft,published,archived'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
        ]);
        if ($data === []) throw ValidationException::withMessages(['notice' => 'At least one field must be provided.']);

        DB::transaction(function () use ($institution, $record, $data, $request, $auditLogger): void {
            $before = $record->only(['title', 'body', 'audience', 'priority', 'status', 'expires_at']);
            $record->fill($data);
            if (isset($data['status']) && $data['status'] === 'published' && $record->published_at === null) {
                $record->published_at = now();
            }
            $record->save();
            $auditLogger->record(
                'notice.updated',
                $request->user(),
                $institution,
                $record,
                ['before' => $before, 'after' => $record->only(['title', 'body', 'audience', 'priority', 'status', 'expires_at'])],
                $request,
            );
        });
        return response()->json(['data' => $this->summary($record)]);
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }

    private function summary(Notice $notice): array
    {
        return [
            'id' => $notice->public_id,
            'title' => $notice->title,
            'body' => $notice->body,
            'audience' => $notice->audience,
            'priority' => $notice->priority,
            'status' => $notice->status,
            'published_at' => $notice->published_at?->toIso8601String(),
            'expires_at' => $notice->expires_at?->toIso8601String(),
        ];
    }
}
