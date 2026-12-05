<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SetRequestLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestedLocale = trim((string) $request->header('Accept-Language', ''));
        $fallbackLocale = config('app.locale', 'en');
        $fallbackLocale = in_array($fallbackLocale, ['en', 'bn'], true) ? $fallbackLocale : 'en';
        $locale = in_array($requestedLocale, ['en', 'bn'], true)
            ? $requestedLocale
            : $fallbackLocale;

        $previousLocale = app()->getLocale();
        app()->setLocale($locale);

        try {
            return $next($request);
        } finally {
            app()->setLocale($previousLocale);
        }
    }
}
