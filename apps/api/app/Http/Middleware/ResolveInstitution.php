<?php

namespace App\Http\Middleware;

use App\Models\InstitutionSubscription;
use App\Models\Membership;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolveInstitution
{
    public function handle(Request $request, Closure $next): Response
    {
        $publicId = $request->header('X-Institution-ID');
        if (! is_string($publicId) || $publicId === '') {
            return response()->json(['message' => 'An active institution context is required.'], 400);
        }

        $membership = Membership::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->whereHas('institution', function ($query) use ($publicId): void {
                $query->where('public_id', $publicId)->where('status', 'active');
            })
            ->with('institution')
            ->first();

        if ($membership === null) {
            return response()->json(['message' => 'Institution not found.'], 404);
        }

        $subscription = InstitutionSubscription::query()
            ->with('plan')
            ->where('institution_id', $membership->institution_id)
            ->lockForUpdate()
            ->first();
        if ($subscription !== null) {
            $today = today();
            $changed = false;
            if (in_array($subscription->status, ['trial', 'active'], true)
                && $subscription->ends_on !== null
                && $subscription->ends_on->lt($today)) {
                $graceEnds = $subscription->grace_ends_on;
                if ($graceEnds === null) {
                    $graceDays = $subscription->plan?->grace_days ?? 7;
                    $graceEnds = $subscription->ends_on->copy()->addDays($graceDays);
                    $subscription->grace_ends_on = $graceEnds;
                }
                if ($today->lte($graceEnds)) {
                    $subscription->status = 'grace';
                    $subscription->read_only = false;
                } else {
                    $subscription->status = 'expired';
                    $subscription->read_only = true;
                }
                $changed = true;
            } elseif ($subscription->status === 'cancelled') {
                $subscription->read_only = true;
                $changed = true;
            }
            if ($changed) $subscription->save();
            $request->attributes->set('currentSubscription', $subscription);
            if ($subscription->read_only
                && ! in_array(strtoupper($request->method()), ['GET', 'HEAD', 'OPTIONS'], true)) {
                return response()->json([
                    'message' => 'This institution is in read-only mode because its subscription is expired.',
                ], 423);
            }
        }

        $request->attributes->set('currentInstitution', $membership->institution);
        $request->attributes->set('currentMembership', $membership);

        return $next($request);
    }
}
