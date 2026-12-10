<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\Student;
use App\Models\TransportDriver;
use App\Models\TransportFeeAssignment;
use App\Models\TransportFeeConfiguration;
use App\Models\TransportRoute;
use App\Models\TransportRouteStop;
use App\Models\TransportStudentAssignment;
use App\Models\TransportVehicle;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class TransportService
{
    public function __construct(private readonly AuditLogger $auditLogger)
    {
    }

    public function vehicles(Institution $institution): array
    {
        return TransportVehicle::query()->where('institution_id', $institution->id)->orderBy('registration_number')
            ->get()->map(fn (TransportVehicle $vehicle): array => [
                'public_id' => $vehicle->public_id,
                'registration_number' => $vehicle->registration_number,
                'description' => $vehicle->description,
                'capacity' => $vehicle->capacity,
                'status' => $vehicle->status,
            ])->all();
    }

    public function createVehicle(Institution $institution, User $actor, array $data, Request $request): array
    {
        $vehicle = DB::transaction(function () use ($institution, $actor, $data, $request): TransportVehicle {
            $vehicle = TransportVehicle::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'registration_number' => trim($data['registration_number']),
                'description' => isset($data['description']) ? trim($data['description']) : null,
                'capacity' => $data['capacity'],
                'status' => $data['status'] ?? 'active',
            ]);
            $this->auditLogger->record('transport.vehicle.created', $actor, $institution, $vehicle, [
                'registration_number' => $vehicle->registration_number,
                'capacity' => $vehicle->capacity,
                'status' => $vehicle->status,
            ], $request);
            return $vehicle;
        });
        return [
            'public_id' => $vehicle->public_id,
            'registration_number' => $vehicle->registration_number,
            'description' => $vehicle->description,
            'capacity' => $vehicle->capacity,
            'status' => $vehicle->status,
        ];
    }

    public function drivers(Institution $institution): array
    {
        return TransportDriver::query()->where('institution_id', $institution->id)->orderBy('full_name')
            ->get()->map(fn (TransportDriver $driver): array => $this->driverSummary($driver))->all();
    }

    public function createDriver(Institution $institution, User $actor, array $data, Request $request): array
    {
        $driver = DB::transaction(function () use ($institution, $actor, $data, $request): TransportDriver {
            $driver = TransportDriver::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'full_name' => trim($data['full_name']),
                'phone' => $data['phone'] ?? null,
                'license_number' => trim($data['license_number']),
                'license_expires_on' => $data['license_expires_on'],
                'status' => $data['status'] ?? 'active',
            ]);
            $this->auditLogger->record('transport.driver.created', $actor, $institution, $driver, [
                'license_expires_on' => $driver->license_expires_on->toDateString(),
                'status' => $driver->status,
            ], $request);
            return $driver;
        });
        return $this->driverSummary($driver);
    }

    public function routes(Institution $institution): array
    {
        return TransportRoute::query()->with(['vehicle', 'driver', 'stops'])
            ->where('institution_id', $institution->id)->orderBy('name')->get()
            ->map(fn (TransportRoute $route): array => $this->routeSummary($route))->all();
    }

    public function createRoute(Institution $institution, User $actor, array $data, Request $request): array
    {
        try {
            $route = DB::transaction(function () use ($institution, $actor, $data, $request): TransportRoute {
                if (TransportRoute::query()->where('institution_id', $institution->id)
                    ->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['name']))])->exists()) {
                    throw new ConflictHttpException('A route with this name already exists.');
                }
                $vehicle = TransportVehicle::query()->where('institution_id', $institution->id)
                    ->where('public_id', $data['vehicle_public_id'])->lockForUpdate()->first();
                if ($vehicle === null) {
                    throw new NotFoundHttpException('Vehicle not found.');
                }
                if ($vehicle->status !== 'active') {
                    throw ValidationException::withMessages(['vehicle_public_id' => 'An active vehicle is required.']);
                }
                $driver = $this->activeLicensedDriver($institution, $data['driver_public_id']);
                if (($data['status'] ?? 'active') === 'active' && TransportRoute::query()
                    ->where('institution_id', $institution->id)->where('status', 'active')
                    ->where(function ($query) use ($vehicle, $driver): void {
                        $query->where('vehicle_id', $vehicle->id)->orWhere('driver_id', $driver->id);
                    })->exists()) {
                    throw new ConflictHttpException('An active route already uses this vehicle or driver.');
                }
                $this->assertUniqueStopNames($data['stops']);

                $route = TransportRoute::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'name' => trim($data['name']),
                    'vehicle_id' => $vehicle->id,
                    'driver_id' => $driver->id,
                    'status' => $data['status'] ?? 'active',
                ]);
                foreach ($data['stops'] as $index => $stop) {
                    TransportRouteStop::query()->create([
                        'public_id' => (string) Str::ulid(),
                        'institution_id' => $institution->id,
                        'route_id' => $route->id,
                        'stop_order' => $index + 1,
                        'name' => trim($stop['name']),
                        'address' => isset($stop['address']) ? trim($stop['address']) : null,
                    ]);
                }
                $this->auditLogger->record('transport.route.created', $actor, $institution, $route, [
                    'vehicle_public_id' => $vehicle->public_id,
                    'driver_public_id' => $driver->public_id,
                    'stop_count' => count($data['stops']),
                ], $request);
                return $route->load(['vehicle', 'driver', 'stops']);
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new ConflictHttpException('The route name or active vehicle/driver is already in use.', $exception);
            }
            throw $exception;
        }
        return $this->routeSummary($route);
    }

    public function students(Institution $institution): array
    {
        return Student::query()->where('institution_id', $institution->id)->where('status', 'admitted')
            ->orderBy('full_name')->get(['public_id', 'student_number', 'full_name'])
            ->map(fn (Student $student): array => [
                'public_id' => $student->public_id,
                'student_number' => $student->student_number,
                'full_name' => $student->full_name,
            ])->all();
    }

    public function studentAssignments(Institution $institution): array
    {
        return TransportStudentAssignment::query()->with(['student', 'route', 'stop'])
            ->where('institution_id', $institution->id)->orderByDesc('created_at')->get()
            ->map(fn (TransportStudentAssignment $assignment): array => [
                'public_id' => $assignment->public_id,
                'student_public_id' => $assignment->student->public_id,
                'student_number' => $assignment->student->student_number,
                'student_name' => $assignment->student->full_name,
                'route_public_id' => $assignment->route->public_id,
                'route_name' => $assignment->route->name,
                'stop_public_id' => $assignment->stop->public_id,
                'stop_name' => $assignment->stop->name,
                'starts_on' => $assignment->starts_on->toDateString(),
                'ends_on' => $assignment->ends_on?->toDateString(),
                'status' => $assignment->status,
            ])->all();
    }

    public function assignStudent(Institution $institution, User $actor, array $data, Request $request): array
    {
        try {
            return DB::transaction(function () use ($institution, $actor, $data, $request): array {
                $student = Student::query()->where('institution_id', $institution->id)
                    ->where('public_id', $data['student_public_id'])->lockForUpdate()->first();
                if ($student === null) {
                    throw new NotFoundHttpException('Student not found.');
                }
                if ($student->status !== 'admitted') {
                    throw ValidationException::withMessages(['student_public_id' => 'An admitted student is required.']);
                }
                $route = TransportRoute::query()->where('institution_id', $institution->id)
                    ->where('public_id', $data['route_public_id'])->lockForUpdate()->first();
                if ($route === null) {
                    throw new NotFoundHttpException('Route not found.');
                }
                if ($route->status !== 'active') {
                    throw ValidationException::withMessages(['route_public_id' => 'An active route is required.']);
                }
                $vehicle = TransportVehicle::query()->where('institution_id', $institution->id)
                    ->whereKey($route->vehicle_id)->lockForUpdate()->firstOrFail();
                if ($vehicle->status !== 'active') {
                    throw ValidationException::withMessages(['route_public_id' => 'The route vehicle is inactive.']);
                }
                $driver = TransportDriver::query()->where('institution_id', $institution->id)
                    ->whereKey($route->driver_id)->firstOrFail();
                if ($driver->status !== 'active' || $driver->license_expires_on->lt(today())) {
                    throw ValidationException::withMessages(['route_public_id' => 'The route driver is inactive or has an expired license.']);
                }
                $stop = TransportRouteStop::query()->where('institution_id', $institution->id)
                    ->where('route_id', $route->id)->where('public_id', $data['stop_public_id'])->first();
                if ($stop === null) {
                    throw new NotFoundHttpException('Stop not found on this route.');
                }
                if (TransportStudentAssignment::query()->where('institution_id', $institution->id)
                    ->where('student_id', $student->id)->where('status', 'active')->exists()) {
                    throw new ConflictHttpException('This student already has an active transport assignment.');
                }
                $activeCount = TransportStudentAssignment::query()->where('institution_id', $institution->id)
                    ->where('route_id', $route->id)->where('status', 'active')->count();
                if ($activeCount >= $vehicle->capacity) {
                    throw new ConflictHttpException('The assigned vehicle has no remaining capacity.');
                }

                $assignment = TransportStudentAssignment::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'student_id' => $student->id,
                    'route_id' => $route->id,
                    'stop_id' => $stop->id,
                    'starts_on' => $data['starts_on'],
                    'ends_on' => $data['ends_on'] ?? null,
                    'status' => 'active',
                ]);
                $this->auditLogger->record('transport.student.assigned', $actor, $institution, $assignment, [
                    'student_public_id' => $student->public_id,
                    'route_public_id' => $route->public_id,
                    'stop_public_id' => $stop->public_id,
                ], $request);
                return [
                    'public_id' => $assignment->public_id,
                    'student_public_id' => $student->public_id,
                    'route_public_id' => $route->public_id,
                    'stop_public_id' => $stop->public_id,
                    'starts_on' => $assignment->starts_on->toDateString(),
                    'ends_on' => $assignment->ends_on?->toDateString(),
                    'status' => $assignment->status,
                ];
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new ConflictHttpException('This student already has an active transport assignment.', $exception);
            }
            throw $exception;
        }
    }

    public function feeConfigurations(Institution $institution): array
    {
        return TransportFeeConfiguration::query()->where('institution_id', $institution->id)
            ->orderBy('name')->get()->map(fn (TransportFeeConfiguration $fee): array => [
                'public_id' => $fee->public_id,
                'name' => $fee->name,
                'amount_minor' => $fee->amount_minor,
                'billing_period' => $fee->billing_period,
                'currency' => $fee->currency,
                'status' => $fee->status,
            ])->all();
    }

    public function createFeeConfiguration(Institution $institution, User $actor, array $data, Request $request): array
    {
        $fee = DB::transaction(function () use ($institution, $actor, $data, $request): TransportFeeConfiguration {
            $fee = TransportFeeConfiguration::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'name' => trim($data['name']),
                'amount_minor' => $data['amount_minor'],
                'billing_period' => $data['billing_period'],
                'currency' => 'BDT',
                'status' => $data['status'] ?? 'active',
            ]);
            $this->auditLogger->record('transport.fee.configuration_created', $actor, $institution, $fee, [
                'amount_minor' => $fee->amount_minor,
                'billing_period' => $fee->billing_period,
            ], $request);
            return $fee;
        });
        return [
            'public_id' => $fee->public_id,
            'name' => $fee->name,
            'amount_minor' => $fee->amount_minor,
            'billing_period' => $fee->billing_period,
            'currency' => $fee->currency,
            'status' => $fee->status,
        ];
    }

    public function feeAssignments(Institution $institution): array
    {
        return TransportFeeAssignment::query()->with(['student', 'feeConfiguration'])
            ->where('institution_id', $institution->id)->orderByDesc('assigned_at')->get()
            ->map(fn (TransportFeeAssignment $assignment): array => [
                'public_id' => $assignment->public_id,
                'student_public_id' => $assignment->student->public_id,
                'student_number' => $assignment->student->student_number,
                'student_name' => $assignment->student->full_name,
                'fee_public_id' => $assignment->feeConfiguration->public_id,
                'fee_name' => $assignment->feeConfiguration->name,
                'amount_minor' => $assignment->feeConfiguration->amount_minor,
                'billing_period' => $assignment->feeConfiguration->billing_period,
                'currency' => $assignment->feeConfiguration->currency,
                'assigned_at' => $assignment->assigned_at->toIso8601String(),
                'invoice_linked' => false,
            ])->all();
    }

    public function assignFee(Institution $institution, User $actor, array $data, Request $request): array
    {
        try {
            return DB::transaction(function () use ($institution, $actor, $data, $request): array {
                $fee = TransportFeeConfiguration::query()->where('institution_id', $institution->id)
                    ->where('public_id', $data['fee_public_id'])->first();
                if ($fee === null) {
                    throw new NotFoundHttpException('Transport fee configuration not found.');
                }
                if ($fee->status !== 'active') {
                    throw ValidationException::withMessages(['fee_public_id' => 'An active transport fee is required.']);
                }
                $student = Student::query()->where('institution_id', $institution->id)
                    ->where('public_id', $data['student_public_id'])->lockForUpdate()->first();
                if ($student === null) {
                    throw new NotFoundHttpException('Student not found.');
                }
                if ($student->status !== 'admitted') {
                    throw ValidationException::withMessages(['student_public_id' => 'An admitted student is required.']);
                }
                if (! TransportStudentAssignment::query()->where('institution_id', $institution->id)
                    ->where('student_id', $student->id)->where('status', 'active')->exists()) {
                    throw ValidationException::withMessages(['student_public_id' => 'A transport fee requires an active route assignment.']);
                }
                $assignment = TransportFeeAssignment::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'fee_configuration_id' => $fee->id,
                    'student_id' => $student->id,
                    'assigned_at' => now(),
                ]);
                $this->auditLogger->record('transport.fee.assigned', $actor, $institution, $assignment, [
                    'student_public_id' => $student->public_id,
                    'fee_public_id' => $fee->public_id,
                    'amount_minor' => $fee->amount_minor,
                    'invoice_linked' => false,
                ], $request);
                return [
                    'public_id' => $assignment->public_id,
                    'student_public_id' => $student->public_id,
                    'fee_public_id' => $fee->public_id,
                    'amount_minor' => $fee->amount_minor,
                    'billing_period' => $fee->billing_period,
                    'currency' => $fee->currency,
                    'invoice_linked' => false,
                ];
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new ConflictHttpException('This transport fee is already assigned to this student.', $exception);
            }
            throw $exception;
        }
    }

    private function activeLicensedDriver(Institution $institution, string $publicId): TransportDriver
    {
        $driver = TransportDriver::query()->where('institution_id', $institution->id)
            ->where('public_id', $publicId)->lockForUpdate()->first();
        if ($driver === null) {
            throw new NotFoundHttpException('Driver not found.');
        }
        if ($driver->status !== 'active' || $driver->license_expires_on->lt(today())) {
            throw ValidationException::withMessages(['driver_public_id' => 'An active driver with a valid license is required.']);
        }
        return $driver;
    }

    private function assertUniqueStopNames(array $stops): void
    {
        $names = array_map(static fn (array $stop): string => mb_strtolower(trim($stop['name'])), $stops);
        if (count($names) !== count(array_unique($names))) {
            throw ValidationException::withMessages(['stops' => 'Stop names must be unique within a route.']);
        }
    }

    private function driverSummary(TransportDriver $driver): array
    {
        return [
            'public_id' => $driver->public_id,
            'full_name' => $driver->full_name,
            'phone' => $driver->phone,
            'license_number' => $driver->license_number,
            'license_expires_on' => $driver->license_expires_on->toDateString(),
            'status' => $driver->status,
        ];
    }

    private function routeSummary(TransportRoute $route): array
    {
        return [
            'public_id' => $route->public_id,
            'name' => $route->name,
            'status' => $route->status,
            'vehicle' => [
                'public_id' => $route->vehicle->public_id,
                'registration_number' => $route->vehicle->registration_number,
                'capacity' => $route->vehicle->capacity,
                'status' => $route->vehicle->status,
            ],
            'driver' => [
                'public_id' => $route->driver->public_id,
                'full_name' => $route->driver->full_name,
                'license_expires_on' => $route->driver->license_expires_on->toDateString(),
                'status' => $route->driver->status,
            ],
            'stops' => $route->stops->sortBy('stop_order')->values()->map(fn (TransportRouteStop $stop): array => [
                'public_id' => $stop->public_id,
                'stop_order' => $stop->stop_order,
                'name' => $stop->name,
                'address' => $stop->address,
            ])->all(),
        ];
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return in_array((string) $exception->getCode(), ['23000', '23505'], true);
    }
}
