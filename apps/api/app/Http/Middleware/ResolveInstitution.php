<?php

namespace App\Http\Middleware;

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

        $request->attributes->set('currentInstitution', $membership->institution);
        $request->attributes->set('currentMembership', $membership);

        return $next($request);
    }
}
