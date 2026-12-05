<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use RuntimeException;

class ReadinessProbe
{
    public function database(): void
    {
        DB::select('SELECT 1');
    }

    public function redis(): void
    {
        if (Redis::connection()->ping() === false) {
            throw new RuntimeException('Redis did not respond to PING.');
        }
    }
}
