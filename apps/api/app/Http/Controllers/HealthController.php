<?php

namespace App\Http\Controllers;

use App\Services\ReadinessProbe;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

final class HealthController
{
    public function __construct(private readonly ReadinessProbe $probe)
    {
    }

    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->check('database', fn () => $this->probe->database()),
            'redis' => $this->check('redis', fn () => $this->probe->redis()),
        ];
        $ready = ! in_array('unavailable', $checks, true);

        return response()->json([
            'status' => $ready ? 'ok' : 'unavailable',
            'checks' => $checks,
        ], $ready ? 200 : 503);
    }

    private function check(string $dependency, callable $probe): string
    {
        try {
            $probe();

            return 'ok';
        } catch (Throwable $exception) {
            Log::error('EMS readiness check failed.', [
                'dependency' => $dependency,
                'exception' => $exception::class,
            ]);

            return 'unavailable';
        }
    }
}
