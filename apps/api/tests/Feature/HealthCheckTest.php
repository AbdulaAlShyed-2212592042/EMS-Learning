<?php

namespace Tests\Feature;

use App\Services\ReadinessProbe;
use Illuminate\Support\Facades\Log;
use Mockery;
use PDOException;
use Tests\TestCase;

final class HealthCheckTest extends TestCase
{
    public function test_readiness_reports_success_only_when_database_and_redis_are_available(): void
    {
        $probe = Mockery::mock(ReadinessProbe::class);
        $probe->shouldReceive('database')->once();
        $probe->shouldReceive('redis')->once();
        $this->app->instance(ReadinessProbe::class, $probe);

        $this->getJson('/api/v1/health/ready')
            ->assertOk()
            ->assertExactJson([
                'status' => 'ok',
                'checks' => [
                    'database' => 'ok',
                    'redis' => 'ok',
                ],
            ]);
    }

    public function test_readiness_returns_service_unavailable_without_exposing_dependency_errors(): void
    {
        $probe = Mockery::mock(ReadinessProbe::class);
        $probe->shouldReceive('database')
            ->once()
            ->andThrow(new PDOException('private connection detail'));
        $probe->shouldReceive('redis')->once();
        $this->app->instance(ReadinessProbe::class, $probe);
        Log::spy();

        $this->getJson('/api/v1/health/ready')
            ->assertStatus(503)
            ->assertExactJson([
                'status' => 'unavailable',
                'checks' => [
                    'database' => 'unavailable',
                    'redis' => 'ok',
                ],
            ])
            ->assertDontSee('private connection detail');

        Log::shouldHaveReceived('error')
            ->once()
            ->with('EMS readiness check failed.', Mockery::type('array'));
    }
}
