<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InventoryController
{
    public function suppliers(Request $request, InventoryService $inventory): JsonResponse
    {
        return response()->json(['data' => $inventory->suppliers($this->institution($request))]);
    }

    public function storeSupplier(Request $request, InventoryService $inventory): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'contact_name' => ['nullable', 'string', 'max:180'],
            'email' => ['nullable', 'email', 'max:254'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
        return response()->json([
            'data' => $inventory->createSupplier($this->institution($request), $request->user(), $data, $request),
        ], 201);
    }

    public function categories(Request $request, InventoryService $inventory): JsonResponse
    {
        return response()->json(['data' => $inventory->categories($this->institution($request))]);
    }

    public function storeCategory(Request $request, InventoryService $inventory): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        return response()->json([
            'data' => $inventory->createCategory($this->institution($request), $request->user(), $data, $request),
        ], 201);
    }

    public function items(Request $request, InventoryService $inventory): JsonResponse
    {
        return response()->json(['data' => $inventory->items($this->institution($request))]);
    }

    public function storeItem(Request $request, InventoryService $inventory): JsonResponse
    {
        $data = $request->validate([
            'category_public_id' => ['required', 'string', 'size:26'],
            'preferred_supplier_public_id' => ['nullable', 'string', 'size:26'],
            'name' => ['required', 'string', 'max:180'],
            'sku' => ['nullable', 'string', 'max:80'],
            'item_type' => ['required', 'in:asset,furniture,stationery,other'],
            'unit' => ['sometimes', 'string', 'max:30'],
            'reorder_level' => ['sometimes', 'integer', 'between:0,2147483647'],
            'unit_cost_minor' => ['sometimes', 'integer', 'between:0,9000000000000'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
        return response()->json([
            'data' => $inventory->createItem($this->institution($request), $request->user(), $data, $request),
        ], 201);
    }

    public function purchases(Request $request, InventoryService $inventory): JsonResponse
    {
        return response()->json(['data' => $inventory->purchases($this->institution($request))]);
    }

    public function storePurchase(Request $request, InventoryService $inventory): JsonResponse
    {
        $data = $request->validate([
            'supplier_public_id' => ['nullable', 'string', 'size:26'],
            'purchased_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.item_public_id' => ['required', 'string', 'size:26', 'distinct'],
            'lines.*.quantity' => ['required', 'integer', 'between:1,1000000000'],
            'lines.*.unit_cost_minor' => ['required', 'integer', 'between:0,9000000000000'],
        ]);
        return response()->json([
            'data' => $inventory->createPurchase($this->institution($request), $request->user(), $data, $request),
        ], 201);
    }

    public function movements(Request $request, InventoryService $inventory): JsonResponse
    {
        return response()->json(['data' => $inventory->movements($this->institution($request))]);
    }

    public function issue(Request $request, InventoryService $inventory): JsonResponse
    {
        $data = $request->validate([
            'item_public_id' => ['required', 'string', 'size:26'],
            'quantity_delta' => ['required', 'integer', 'between:1,1000000000'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        return response()->json([
            'data' => $inventory->issueStock($this->institution($request), $request->user(), $data, $request),
        ], 201);
    }

    public function adjust(Request $request, InventoryService $inventory): JsonResponse
    {
        $data = $request->validate([
            'item_public_id' => ['required', 'string', 'size:26'],
            'quantity_delta' => ['required', 'integer', 'between:-1000000000,1000000000', 'not_in:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        return response()->json([
            'data' => $inventory->adjustStock($this->institution($request), $request->user(), $data, $request),
        ], 201);
    }

    public function reverse(Request $request, string $movement, InventoryService $inventory): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        return response()->json([
            'data' => $inventory->reverseMovement($this->institution($request), $request->user(), $movement, $data, $request),
        ], 201);
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
