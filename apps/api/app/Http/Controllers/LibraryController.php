<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Services\LibraryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class LibraryController
{
    public function categories(Request $request, LibraryService $library): JsonResponse
    {
        return response()->json(['data' => $library->categories($this->institution($request))]);
    }

    public function storeCategory(Request $request, LibraryService $library): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('library_categories', 'name')->where('institution_id', $institution->id),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
        return response()->json([
            'data' => $library->createCategory($institution, $request->user(), $data, $request),
        ], 201);
    }

    public function books(Request $request, LibraryService $library): JsonResponse
    {
        return response()->json(['data' => $library->books($this->institution($request))]);
    }

    public function storeBook(Request $request, LibraryService $library): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'author' => ['nullable', 'string', 'max:180'],
            'isbn' => [
                'nullable',
                'string',
                'max:32',
                Rule::unique('library_books', 'isbn')->where('institution_id', $institution->id),
            ],
            'category_public_id' => ['nullable', 'string', 'size:26'],
            'total_copies' => ['required', 'integer', 'between:1,1000'],
            'late_fee_per_day_minor' => ['sometimes', 'integer', 'between:0,1000000000'],
        ]);
        return response()->json([
            'data' => $library->createBook($this->institution($request), $request->user(), $data, $request),
        ], 201);
    }

    public function students(Request $request, LibraryService $library): JsonResponse
    {
        return response()->json(['data' => $library->students($this->institution($request))]);
    }

    public function cards(Request $request, LibraryService $library): JsonResponse
    {
        return response()->json(['data' => $library->cards($this->institution($request))]);
    }

    public function storeCard(Request $request, LibraryService $library): JsonResponse
    {
        $institution = $this->institution($request);
        $data = $request->validate([
            'student_public_id' => ['required', 'string', 'size:26'],
            'card_number' => [
                'nullable',
                'string',
                'max:80',
                Rule::unique('library_cards', 'card_number')->where('institution_id', $institution->id),
            ],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ]);
        return response()->json([
            'data' => $library->createCard($this->institution($request), $request->user(), $data, $request),
        ], 201);
    }

    public function updateCardStatus(string $card, Request $request, LibraryService $library): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:active,suspended,expired'],
        ]);
        return response()->json([
            'data' => $library->updateCardStatus(
                $this->institution($request),
                $request->user(),
                $card,
                $data['status'],
                $request,
            ),
        ]);
    }

    public function issues(Request $request, LibraryService $library): JsonResponse
    {
        return response()->json(['data' => $library->issues($this->institution($request))]);
    }

    public function storeIssue(Request $request, LibraryService $library): JsonResponse
    {
        $data = $request->validate([
            'card_public_id' => ['required', 'string', 'size:26'],
            'copy_public_id' => ['required', 'string', 'size:26'],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        return response()->json([
            'data' => $library->issue($this->institution($request), $request->user(), $data, $request),
        ], 201);
    }

    public function returnIssue(string $issue, Request $request, LibraryService $library): JsonResponse
    {
        return response()->json([
            'data' => $library->return($this->institution($request), $request->user(), $issue, $request),
        ]);
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
