<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Services\TransportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class TransportController
{
    public function vehicles(Request $request, TransportService $transport): JsonResponse
    {
        return response()->json(['data' => $transport->vehicles($this->institution($request))]);
    }

    public function storeVehicle(Request $request, TransportService $transport): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'registration_number' => [
                'required', 'string', 'max:80',
                Rule::unique('transport_vehicles', 'registration_number')->where('institution_id', $institution->id),
            ],
            'description' => ['nullable', 'string', 'max:160'],
            'capacity' => ['required', 'integer', 'between:1,1000'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
        return response()->json([
            'data' => $transport->createVehicle($institution, $request->user(), $data, $request),
        ], 201);
    }

    public function drivers(Request $request, TransportService $transport): JsonResponse
    {
        return response()->json(['data' => $transport->drivers($this->institution($request))]);
    }

    public function storeDriver(Request $request, TransportService $transport): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:180'],
            'phone' => ['nullable', 'string', 'max:40'],
            'license_number' => [
                'required', 'string', 'max:100',
                Rule::unique('transport_drivers', 'license_number')->where('institution_id', $institution->id),
            ],
            'license_expires_on' => ['required', 'date_format:Y-m-d', 'after:today'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
        return response()->json([
            'data' => $transport->createDriver($institution, $request->user(), $data, $request),
        ], 201);
    }

    public function routes(Request $request, TransportService $transport): JsonResponse
    {
        return response()->json(['data' => $transport->routes($this->institution($request))]);
    }

    public function storeRoute(Request $request, TransportService $transport): JsonResponse
    {
        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('transport_routes', 'name')->where('institution_id', $this->institution($request)->id),
            ],
            'vehicle_public_id' => ['required', 'string', 'size:26'],
            'driver_public_id' => ['required', 'string', 'size:26'],
            'status' => ['sometimes', 'in:active,inactive'],
            'stops' => ['required', 'array', 'min:1', 'max:100'],
            'stops.*.name' => ['required', 'string', 'max:120'],
            'stops.*.address' => ['nullable', 'string', 'max:500'],
        ]);
        return response()->json([
            'data' => $transport->createRoute($this->institution($request), $request->user(), $data, $request),
        ], 201);
    }

    public function students(Request $request, TransportService $transport): JsonResponse
    {
        return response()->json(['data' => $transport->students($this->institution($request))]);
    }

    public function assignments(Request $request, TransportService $transport): JsonResponse
    {
        return response()->json(['data' => $transport->studentAssignments($this->institution($request))]);
    }

    public function storeAssignment(Request $request, TransportService $transport): JsonResponse
    {
        $data = $request->validate([
            'student_public_id' => ['required', 'string', 'size:26'],
            'route_public_id' => ['required', 'string', 'size:26'],
            'stop_public_id' => ['required', 'string', 'size:26'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ]);
        return response()->json([
            'data' => $transport->assignStudent($this->institution($request), $request->user(), $data, $request),
        ], 201);
    }

    public function feeConfigurations(Request $request, TransportService $transport): JsonResponse
    {
        return response()->json(['data' => $transport->feeConfigurations($this->institution($request))]);
    }

    public function storeFeeConfiguration(Request $request, TransportService $transport): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('transport_fee_configurations', 'name')->where('institution_id', $institution->id),
            ],
            'amount_minor' => ['required', 'integer', 'between:1,100000000000'],
            'billing_period' => ['required', 'in:monthly,termly,annual,one_time'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
        return response()->json([
            'data' => $transport->createFeeConfiguration($institution, $request->user(), $data, $request),
        ], 201);
    }

    public function feeAssignments(Request $request, TransportService $transport): JsonResponse
    {
        return response()->json(['data' => $transport->feeAssignments($this->institution($request))]);
    }

    public function storeFeeAssignment(Request $request, TransportService $transport): JsonResponse
    {
        $data = $request->validate([
            'student_public_id' => ['required', 'string', 'size:26'],
            'fee_public_id' => ['required', 'string', 'size:26'],
        ]);
        return response()->json([
            'data' => $transport->assignFee($this->institution($request), $request->user(), $data, $request),
        ], 201);
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
