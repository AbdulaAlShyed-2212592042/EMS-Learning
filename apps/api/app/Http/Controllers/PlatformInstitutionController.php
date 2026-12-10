<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\InstitutionSubscription;
use App\Models\SubscriptionPlan;
use App\Models\PlatformSetting;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Support\Str;

final class PlatformInstitutionController
{
    public function index(): JsonResponse
    {
        $institutions = Institution::query()
            ->with(['creator:id,public_id,name,email', 'subscription.plan'])
            ->orderByDesc('created_at')
            ->paginate(50);

        return response()->json([
            'data' => $institutions->getCollection()->map(static fn (Institution $institution): array => [
                'id' => $institution->public_id,
                'name' => $institution->name,
                'type' => $institution->institution_type,
                'status' => $institution->status,
                'submitted_at' => $institution->created_at->toIso8601String(),
                'subscription' => $institution->subscription ? [
                    'status' => $institution->subscription->status,
                    'plan' => $institution->subscription->plan?->name,
                    'ends_on' => $institution->subscription->ends_on?->toDateString(),
                    'grace_ends_on' => $institution->subscription->grace_ends_on?->toDateString(),
                    'read_only' => $institution->subscription->read_only,
                ] : null,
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

    public function plans(): JsonResponse
    {
        return response()->json(['data' => SubscriptionPlan::query()->orderBy('price_minor')->orderBy('name')->get()]);
    }

    public function storePlan(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:subscription_plans,code'],
            'name' => ['required', 'string', 'max:120'],
            'price_minor' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'billing_period' => ['required', 'in:monthly,annual'],
            'trial_days' => ['required', 'integer', 'between:0,365'],
            'grace_days' => ['required', 'integer', 'between:0,365'],
            'student_limit' => ['nullable', 'integer', 'between:1,65535'],
            'staff_limit' => ['nullable', 'integer', 'between:1,65535'],
        ]);
        $plan = SubscriptionPlan::query()->create([
            'public_id' => (string) Str::ulid(),
            'code' => mb_strtolower(trim($data['code'])),
            'name' => trim($data['name']),
            'price_minor' => $data['price_minor'],
            'currency' => 'BDT',
            'billing_period' => $data['billing_period'],
            'trial_days' => $data['trial_days'],
            'grace_days' => $data['grace_days'],
            'student_limit' => $data['student_limit'] ?? null,
            'staff_limit' => $data['staff_limit'] ?? null,
            'is_active' => true,
        ]);
        $auditLogger->record('subscription.plan.created', $request->user(), null, $plan, ['code' => $plan->code], $request);
        return response()->json(['data' => $plan], 201);
    }

    public function updateSubscription(
        Institution $institution,
        Request $request,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $data = $request->validate([
            'plan_public_id' => ['nullable', 'string', 'size:26'],
            'status' => ['required', 'in:trial,active,grace,expired,cancelled'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
            'grace_ends_on' => ['nullable', 'date_format:Y-m-d'],
            'read_only' => ['sometimes', 'boolean'],
            'auto_renew' => ['sometimes', 'boolean'],
        ]);
        $subscription = DB::transaction(function () use ($institution, $request, $data, $auditLogger): InstitutionSubscription {
            $locked = InstitutionSubscription::query()->where('institution_id', $institution->id)->lockForUpdate()->first();
            if ($locked === null) {
                $locked = new InstitutionSubscription();
                $locked->public_id = (string) Str::ulid();
                $locked->institution_id = $institution->id;
            }
            if (isset($data['plan_public_id'])) {
                $plan = SubscriptionPlan::query()->where('public_id', $data['plan_public_id'])->where('is_active', true)->first();
                if ($plan === null) throw new NotFoundHttpException('Subscription plan not found.');
                $locked->plan_id = $plan->id;
            }
            $locked->status = $data['status'];
            $locked->starts_on = $data['starts_on'] ?? $locked->starts_on;
            $locked->ends_on = $data['ends_on'] ?? $locked->ends_on;
            $locked->grace_ends_on = $data['grace_ends_on'] ?? $locked->grace_ends_on;
            $locked->read_only = $data['read_only'] ?? ($data['status'] === 'expired' || $data['status'] === 'cancelled');
            $locked->auto_renew = $data['auto_renew'] ?? false;
            $locked->save();
            $auditLogger->record('subscription.updated', $request->user(), $institution, $locked, [
                'status' => $locked->status,
                'read_only' => $locked->read_only,
                'ends_on' => $locked->ends_on?->toDateString(),
            ], $request);
            return $locked;
        });
        $subscription->load('plan');
        return response()->json(['data' => $subscription]);
    }

    public function usage(Institution $institution): JsonResponse
    {
        $subscription = InstitutionSubscription::query()->with('plan')->where('institution_id', $institution->id)->first();
        $studentCount = DB::table('students')->where('institution_id', $institution->id)->count();
        $employeeCount = DB::table('employees')->where('institution_id', $institution->id)->count();
        $plan = $subscription?->plan;
        return response()->json(['data' => [
            'institution_id' => $institution->public_id,
            'name' => $institution->name,
            'students' => $studentCount,
            'employees' => $employeeCount,
            'student_limit' => $plan?->student_limit,
            'staff_limit' => $plan?->staff_limit,
            'subscription_status' => $subscription?->status,
            'read_only' => $subscription?->read_only ?? false,
        ]]);
    }

    public function systemReport(): JsonResponse
    {
        $institutionCounts = Institution::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $subscriptionCounts = InstitutionSubscription::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return response()->json(['data' => [
            'institutions' => [
                'total' => Institution::query()->count(),
                'active' => (int) ($institutionCounts['active'] ?? 0),
                'pending' => (int) ($institutionCounts['pending'] ?? 0),
                'inactive' => (int) ($institutionCounts['inactive'] ?? 0),
            ],
            'subscriptions' => [
                'total' => InstitutionSubscription::query()->count(),
                'trial' => (int) ($subscriptionCounts['trial'] ?? 0),
                'active' => (int) ($subscriptionCounts['active'] ?? 0),
                'grace' => (int) ($subscriptionCounts['grace'] ?? 0),
                'expired' => (int) ($subscriptionCounts['expired'] ?? 0),
                'cancelled' => (int) ($subscriptionCounts['cancelled'] ?? 0),
                'read_only' => InstitutionSubscription::query()->where('read_only', true)->count(),
            ],
            'users' => [
                'active_memberships' => DB::table('memberships')->where('status', 'active')->count(),
                'students' => DB::table('students')->count(),
                'employees' => DB::table('employees')->count(),
            ],
            'support' => [
                'open_tickets' => SupportTicket::query()->whereIn('status', ['open', 'pending'])->count(),
                'resolved_tickets' => SupportTicket::query()->whereIn('status', ['resolved', 'closed'])->count(),
            ],
        ]]);
    }

    public function settings(): JsonResponse
    {
        $settings = DB::table('platform_settings')
            ->orderBy('key')
            ->get(['key', 'value'])
            ->map(static fn ($setting): array => [
                'key' => $setting->key,
                'value' => $setting->value,
            ])
            ->values();
        return response()->json(['data' => $settings]);
    }

    public function updateSettings(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $data = $request->validate([
            'platform_name' => ['required', 'string', 'min:2', 'max:120'],
            'support_email' => ['nullable', 'email', 'max:180'],
            'default_trial_days' => ['required', 'integer', 'between:0,365'],
            'default_grace_days' => ['required', 'integer', 'between:0,365'],
        ]);
        $allowed = [
            'platform_name',
            'support_email',
            'default_trial_days',
            'default_grace_days',
        ];
        DB::transaction(function () use ($request, $data, $allowed, $auditLogger): void {
            foreach ($allowed as $key) {
                $value = $data[$key] === null ? null : (string) $data[$key];
                DB::table('platform_settings')->where('key', $key)->update([
                    'value' => $value,
                    'updated_at' => now(),
                ]);
            }
            $auditLogger->record(
                'platform.settings.updated',
                $request->user(),
                null,
                PlatformSetting::query()->where('key', 'platform_name')->firstOrFail(),
                $data,
                $request,
            );
        });
        return $this->settings();
    }

    public function supportIndex(Request $request): JsonResponse
    {
        $query = SupportTicket::query()->with(['institution:id,public_id,name', 'creator:id,public_id,name,email']);
        if ($request->filled('status')) $query->where('status', $request->string('status'));
        return response()->json(['data' => $query->latest()->paginate(50)]);
    }

    public function supportShow(SupportTicket $ticket): JsonResponse
    {
        $ticket->load(['institution:id,public_id,name', 'creator:id,public_id,name,email', 'messages.user:id,public_id,name']);
        return response()->json(['data' => $ticket]);
    }

    public function supportMessage(SupportTicket $ticket, Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:5000'],
            'status' => ['nullable', 'in:open,pending,resolved,closed'],
        ]);
        $message = DB::transaction(function () use ($ticket, $request, $data, $auditLogger): SupportTicketMessage {
            $message = SupportTicketMessage::query()->create([
                'public_id' => (string) Str::ulid(),
                'ticket_id' => $ticket->id,
                'institution_id' => $ticket->institution_id,
                'user_id' => $request->user()->id,
                'message' => trim($data['message']),
            ]);
            if (isset($data['status'])) {
                $ticket->forceFill([
                    'status' => $data['status'],
                    'closed_at' => in_array($data['status'], ['resolved', 'closed'], true) ? now() : null,
                ])->save();
            }
            $auditLogger->record('support.ticket.replied', $request->user(), $ticket->institution, $ticket, [
                'status' => $ticket->status,
            ], $request);
            return $message;
        });
        return response()->json(['data' => $message->load('user:id,public_id,name')], 201);
    }

    public function institutionSupportIndex(Request $request): JsonResponse
    {
        $institution = $request->attributes->get('currentInstitution');
        $tickets = SupportTicket::query()->with(['creator:id,public_id,name,email'])
            ->where('institution_id', $institution->id)->latest()->paginate(50);
        return response()->json(['data' => $tickets->items(), 'meta' => [
            'current_page' => $tickets->currentPage(),
            'last_page' => $tickets->lastPage(),
            'total' => $tickets->total(),
        ]]);
    }

    public function institutionSupportStore(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $institution = $request->attributes->get('currentInstitution');
        $data = $request->validate([
            'subject' => ['required', 'string', 'min:3', 'max:180'],
            'category' => ['required', 'in:account,billing,technical,data,other'],
            'priority' => ['sometimes', 'in:low,normal,high,urgent'],
            'message' => ['required', 'string', 'min:2', 'max:5000'],
        ]);
        $ticket = DB::transaction(function () use ($institution, $request, $data, $auditLogger): SupportTicket {
            $ticket = SupportTicket::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'created_by' => $request->user()->id,
                'subject' => trim($data['subject']),
                'category' => $data['category'],
                'priority' => $data['priority'] ?? 'normal',
                'status' => 'open',
            ]);
            SupportTicketMessage::query()->create([
                'public_id' => (string) Str::ulid(),
                'ticket_id' => $ticket->id,
                'institution_id' => $institution->id,
                'user_id' => $request->user()->id,
                'message' => trim($data['message']),
            ]);
            $auditLogger->record('support.ticket.created', $request->user(), $institution, $ticket, [
                'category' => $ticket->category,
                'priority' => $ticket->priority,
            ], $request);
            return $ticket;
        });
        return response()->json(['data' => $ticket->load(['messages', 'creator:id,public_id,name,email'])], 201);
    }
}
