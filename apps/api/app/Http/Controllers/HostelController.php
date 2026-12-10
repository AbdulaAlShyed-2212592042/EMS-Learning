<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Services\HostelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HostelController
{
    public function hostels(Request $request, HostelService $hostels): JsonResponse
    {
        return response()->json(['data' => $hostels->hostels($this->institution($request))]);
    }

    public function storeHostel(Request $request, HostelService $hostels): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:500'],
            'gender' => ['required', 'in:male,female,mixed'],
        ]);
        return response()->json(['data' => $hostels->createHostel($this->institution($request), $request->user(), $data, $request)], 201);
    }

    public function rooms(Request $request, HostelService $hostels): JsonResponse
    {
        return response()->json(['data' => $hostels->rooms($this->institution($request))]);
    }

    public function storeRoom(Request $request, HostelService $hostels): JsonResponse
    {
        $data = $request->validate([
            'hostel_public_id' => ['required', 'string', 'size:26'],
            'room_number' => ['required', 'string', 'max:40'],
            'bed_capacity' => ['required', 'integer', 'between:1,100'],
        ]);
        return response()->json(['data' => $hostels->createRoom($this->institution($request), $request->user(), $data, $request)], 201);
    }

    public function students(Request $request, HostelService $hostels): JsonResponse
    {
        return response()->json(['data' => $hostels->students($this->institution($request))]);
    }

    public function allocations(Request $request, HostelService $hostels): JsonResponse
    {
        return response()->json(['data' => $hostels->allocations($this->institution($request))]);
    }

    public function storeAllocation(Request $request, HostelService $hostels): JsonResponse
    {
        $data = $request->validate([
            'hostel_public_id' => ['required', 'string', 'size:26'],
            'room_public_id' => ['required', 'string', 'size:26'],
            'student_public_id' => ['required', 'string', 'size:26'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ]);
        return response()->json(['data' => $hostels->allocate($this->institution($request), $request->user(), $data, $request)], 201);
    }

    public function releaseAllocation(string $allocation, Request $request, HostelService $hostels): JsonResponse
    {
        return response()->json(['data' => $hostels->release($this->institution($request), $request->user(), $allocation, $request)]);
    }

    public function fees(Request $request, HostelService $hostels): JsonResponse
    {
        return response()->json(['data' => $hostels->fees($this->institution($request))]);
    }

    public function storeFee(Request $request, HostelService $hostels): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'amount_minor' => ['required', 'integer', 'between:1,100000000000'],
            'billing_period' => ['required', 'in:monthly,termly,annual,one_time'],
        ]);
        return response()->json(['data' => $hostels->createFee($this->institution($request), $request->user(), $data, $request)], 201);
    }

    public function feeAssignments(Request $request, HostelService $hostels): JsonResponse
    {
        return response()->json(['data' => $hostels->feeAssignments($this->institution($request))]);
    }

    public function storeFeeAssignment(Request $request, HostelService $hostels): JsonResponse
    {
        $data = $request->validate([
            'student_public_id' => ['required', 'string', 'size:26'],
            'fee_public_id' => ['required', 'string', 'size:26'],
        ]);
        return response()->json(['data' => $hostels->assignFee($this->institution($request), $request->user(), $data, $request)], 201);
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
