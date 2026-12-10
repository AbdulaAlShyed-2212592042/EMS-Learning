<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\LibraryBook;
use App\Models\LibraryBookCopy;
use App\Models\LibraryCard;
use App\Models\LibraryCategory;
use App\Models\LibraryFine;
use App\Models\LibraryIssue;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Validation\ValidationException;

final class LibraryService
{
    public function __construct(private readonly AuditLogger $auditLogger)
    {
    }

    public function categories(Institution $institution): array
    {
        return LibraryCategory::query()->where('institution_id', $institution->id)
            ->orderBy('name')->get()
            ->map(fn (LibraryCategory $category): array => [
                'public_id' => $category->public_id,
                'name' => $category->name,
                'description' => $category->description,
            ])->all();
    }

    public function createCategory(Institution $institution, User $actor, array $data, Request $request): array
    {
        $category = DB::transaction(function () use ($institution, $actor, $data, $request): LibraryCategory {
            $category = LibraryCategory::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'name' => trim($data['name']),
                'description' => $data['description'] ?? null,
            ]);
            $this->auditLogger->record('library.category.created', $actor, $institution, $category, [
                'name' => $category->name,
            ], $request);
            return $category;
        });
        return ['public_id' => $category->public_id, 'name' => $category->name, 'description' => $category->description];
    }

    public function books(Institution $institution): array
    {
        return LibraryBook::query()->with('category')->where('institution_id', $institution->id)
            ->with('copies')->orderBy('title')->get()
            ->map(fn (LibraryBook $book): array => $this->bookSummary($book))->all();
    }

    public function createBook(Institution $institution, User $actor, array $data, Request $request): array
    {
        $book = DB::transaction(function () use ($institution, $actor, $data, $request): LibraryBook {
            $categoryId = null;
            if (! empty($data['category_public_id'])) {
                $categoryId = LibraryCategory::query()
                    ->where('institution_id', $institution->id)
                    ->where('public_id', $data['category_public_id'])
                    ->value('id');
                if ($categoryId === null) {
                    throw ValidationException::withMessages(['category_public_id' => 'The selected category is invalid.']);
                }
            }
            $copies = (int) $data['total_copies'];
            $book = LibraryBook::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'category_id' => $categoryId,
                'title' => trim($data['title']),
                'author' => $data['author'] ?? null,
                'isbn' => $data['isbn'] ?? null,
                'total_copies' => $copies,
                'available_copies' => $copies,
                'issued_copies' => 0,
                'late_fee_per_day_minor' => (int) ($data['late_fee_per_day_minor'] ?? 0),
            ]);
            for ($copy = 1; $copy <= $copies; $copy++) {
                LibraryBookCopy::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'book_id' => $book->id,
                    'copy_number' => (string) $copy,
                    'status' => 'available',
                ]);
            }
            $this->auditLogger->record('library.book.created', $actor, $institution, $book, [
                'title' => $book->title,
                'total_copies' => $copies,
            ], $request);
            return $book->load(['category', 'copies']);
        });
        return $this->bookSummary($book);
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

    public function cards(Institution $institution): array
    {
        return LibraryCard::query()->with('student')
            ->where('institution_id', $institution->id)->orderByDesc('created_at')->get()
            ->map(fn (LibraryCard $card): array => $this->cardSummary($card))->all();
    }

    public function createCard(Institution $institution, User $actor, array $data, Request $request): array
    {
        $card = DB::transaction(function () use ($institution, $actor, $data, $request): LibraryCard {
            $student = Student::query()->where('institution_id', $institution->id)
                ->where('public_id', $data['student_public_id'])->lockForUpdate()->first();
            if ($student === null) {
                throw new NotFoundHttpException('Student not found.');
            }
            if ($student->status !== 'admitted') {
                throw ValidationException::withMessages(['student_public_id' => 'A library card requires an admitted student.']);
            }
            if (LibraryCard::query()->where('institution_id', $institution->id)
                ->where('student_id', $student->id)->where('status', 'active')->exists()) {
                throw new ConflictHttpException('This student already has an active library card.');
            }
            $card = LibraryCard::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'student_id' => $student->id,
                'card_number' => $data['card_number'] ?? ('LIB-'.(string) Str::ulid()),
                'status' => 'active',
                'expires_on' => $data['expires_on'] ?? null,
            ]);
            $this->auditLogger->record('library.card.created', $actor, $institution, $card, [
                'student_public_id' => $student->public_id,
                'card_number' => $card->card_number,
            ], $request);
            return $card->load('student');
        });
        return $this->cardSummary($card);
    }

    public function updateCardStatus(
        Institution $institution,
        User $actor,
        string $cardPublicId,
        string $status,
        Request $request,
    ): array {
        $card = DB::transaction(function () use ($institution, $actor, $cardPublicId, $status, $request): LibraryCard {
            $card = LibraryCard::query()->with('student')
                ->where('institution_id', $institution->id)
                ->where('public_id', $cardPublicId)
                ->lockForUpdate()
                ->first();
            if ($card === null) {
                throw new NotFoundHttpException('Library card not found.');
            }
            Student::query()->where('institution_id', $institution->id)
                ->whereKey($card->student_id)->lockForUpdate()->firstOrFail();
            if ($status === 'active' && LibraryCard::query()
                ->where('institution_id', $institution->id)
                ->where('student_id', $card->student_id)
                ->where('status', 'active')
                ->where('id', '<>', $card->id)
                ->exists()) {
                throw new ConflictHttpException('This student already has an active library card.');
            }
            $before = $card->status;
            $card->forceFill(['status' => $status])->save();
            $this->auditLogger->record('library.card.status_changed', $actor, $institution, $card, [
                'before' => $before,
                'after' => $status,
            ], $request);
            return $card;
        });
        return $this->cardSummary($card);
    }

    public function issues(Institution $institution): array
    {
        return LibraryIssue::query()->with(['student', 'book', 'copy', 'fine'])
            ->where('institution_id', $institution->id)->orderByDesc('issued_at')->get()
            ->map(fn (LibraryIssue $issue): array => $this->issueSummary($issue))->all();
    }

    public function issue(Institution $institution, User $actor, array $data, Request $request): array
    {
        try {
            $issue = DB::transaction(function () use ($institution, $actor, $data, $request): LibraryIssue {
                $card = LibraryCard::query()->where('institution_id', $institution->id)
                    ->where('public_id', $data['card_public_id'])->lockForUpdate()->first();
                if ($card === null) {
                    throw new NotFoundHttpException('Library card not found.');
                }
                $student = Student::query()->where('institution_id', $institution->id)
                    ->whereKey($card->student_id)->lockForUpdate()->firstOrFail();
                if ($card->status !== 'active' || ($card->expires_on !== null && $card->expires_on->lt(today()))) {
                    throw ValidationException::withMessages(['card_public_id' => 'The library card is suspended or expired.']);
                }
                if ($student->status !== 'admitted') {
                    throw ValidationException::withMessages(['card_public_id' => 'The card holder is not an admitted student.']);
                }

                $copy = LibraryBookCopy::query()->where('institution_id', $institution->id)
                    ->where('public_id', $data['copy_public_id'])->lockForUpdate()->first();
                if ($copy === null) {
                    throw new NotFoundHttpException('Book copy not found.');
                }
                if ($copy->status !== 'available') {
                    throw new ConflictHttpException('This book copy is not available.');
                }
                $book = LibraryBook::query()->where('institution_id', $institution->id)
                    ->whereKey($copy->book_id)->lockForUpdate()->firstOrFail();
                if ($book->available_copies < 1) {
                    throw new ConflictHttpException('This book is out of stock.');
                }

                $issue = LibraryIssue::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'card_id' => $card->id,
                    'student_id' => $student->id,
                    'book_id' => $book->id,
                    'book_copy_id' => $copy->id,
                    'issued_at' => now(),
                    'due_on' => $data['due_on'],
                    'late_fee_per_day_minor' => $book->late_fee_per_day_minor,
                ]);
                $copy->forceFill(['status' => 'issued'])->save();
                $book->forceFill([
                    'available_copies' => $book->available_copies - 1,
                    'issued_copies' => $book->issued_copies + 1,
                ])->save();
                $this->auditLogger->record('library.issue.created', $actor, $institution, $issue, [
                    'student_public_id' => $student->public_id,
                    'book_public_id' => $book->public_id,
                    'copy_number' => $copy->copy_number,
                    'due_on' => $issue->due_on->toDateString(),
                ], $request);
                return $issue->load(['student', 'book', 'copy', 'fine']);
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                throw new ConflictHttpException('This book copy already has an active issue.', $exception);
            }
            throw $exception;
        }
        return $this->issueSummary($issue);
    }

    public function return(Institution $institution, User $actor, string $issuePublicId, Request $request): array
    {
        $issue = DB::transaction(function () use ($institution, $actor, $issuePublicId, $request): LibraryIssue {
            $issue = LibraryIssue::query()->where('institution_id', $institution->id)
                ->where('public_id', $issuePublicId)->lockForUpdate()->first();
            if ($issue === null) {
                throw new NotFoundHttpException('Library issue not found.');
            }
            if ($issue->returned_at !== null) {
                throw new ConflictHttpException('This issue has already been returned.');
            }
            $copy = LibraryBookCopy::query()->where('institution_id', $institution->id)
                ->whereKey($issue->book_copy_id)->lockForUpdate()->firstOrFail();
            if ($copy->status !== 'issued') {
                throw new ConflictHttpException('The issued copy is not in a returnable state.');
            }
            $book = LibraryBook::query()->where('institution_id', $institution->id)
                ->whereKey($issue->book_id)->lockForUpdate()->firstOrFail();
            $returnedAt = now();
            $daysLate = $returnedAt->toDateString() > $issue->due_on->toDateString()
                ? (int) $issue->due_on->diffInDays($returnedAt->copy()->startOfDay())
                : 0;
            if ($daysLate > 0 && $issue->late_fee_per_day_minor > intdiv(PHP_INT_MAX, $daysLate)) {
                throw ValidationException::withMessages(['issue' => 'The calculated fine exceeds the supported amount range.']);
            }
            $amountMinor = $daysLate * $issue->late_fee_per_day_minor;

            $issue->forceFill(['returned_at' => $returnedAt])->save();
            $copy->forceFill(['status' => 'available'])->save();
            $book->forceFill([
                'available_copies' => $book->available_copies + 1,
                'issued_copies' => $book->issued_copies - 1,
            ])->save();
            if ($daysLate > 0 && $amountMinor > 0) {
                $fine = LibraryFine::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'institution_id' => $institution->id,
                    'issue_id' => $issue->id,
                    'late_days' => $daysLate,
                    'amount_minor' => $amountMinor,
                    'status' => 'outstanding',
                    'assessed_at' => $returnedAt,
                ]);
                $this->auditLogger->record('library.fine.assessed', $actor, $institution, $fine, [
                    'issue_public_id' => $issue->public_id,
                    'late_days' => $daysLate,
                    'amount_minor' => $amountMinor,
                ], $request);
            }
            $this->auditLogger->record('library.issue.returned', $actor, $institution, $issue, [
                'returned_at' => $returnedAt->toIso8601String(),
                'late_days' => $daysLate,
                'fine_minor' => $amountMinor,
            ], $request);
            return $issue->load(['student', 'book', 'copy', 'fine']);
        });

        return $this->issueSummary($issue);
    }

    private function bookSummary(LibraryBook $book): array
    {
        return [
            'public_id' => $book->public_id,
            'title' => $book->title,
            'author' => $book->author,
            'isbn' => $book->isbn,
            'category_public_id' => $book->category?->public_id,
            'category_name' => $book->category?->name,
            'total_copies' => $book->total_copies,
            'available_copies' => $book->available_copies,
            'issued_copies' => $book->issued_copies,
            'late_fee_per_day_minor' => $book->late_fee_per_day_minor,
            'available_copy_ids' => $book->relationLoaded('copies')
                ? $book->copies->where('status', 'available')->map(fn (LibraryBookCopy $copy): array => [
                    'public_id' => $copy->public_id,
                    'copy_number' => $copy->copy_number,
                ])->values()->all()
                : [],
        ];
    }

    private function cardSummary(LibraryCard $card): array
    {
        return [
            'public_id' => $card->public_id,
            'card_number' => $card->card_number,
            'status' => $card->status,
            'expires_on' => $card->expires_on?->toDateString(),
            'student_public_id' => $card->student?->public_id,
            'student_number' => $card->student?->student_number,
            'student_name' => $card->student?->full_name,
        ];
    }

    private function issueSummary(LibraryIssue $issue): array
    {
        return [
            'public_id' => $issue->public_id,
            'book_title' => $issue->book?->title,
            'copy_number' => $issue->copy?->copy_number,
            'student_public_id' => $issue->student?->public_id,
            'student_number' => $issue->student?->student_number,
            'student_name' => $issue->student?->full_name,
            'issued_at' => $issue->issued_at?->toIso8601String(),
            'due_on' => $issue->due_on?->toDateString(),
            'returned_at' => $issue->returned_at?->toIso8601String(),
            'status' => $issue->returned_at === null ? 'active' : 'returned',
            'late_fee_per_day_minor' => $issue->late_fee_per_day_minor,
            'fine' => $issue->fine === null ? null : [
                'public_id' => $issue->fine->public_id,
                'late_days' => $issue->fine->late_days,
                'amount_minor' => $issue->fine->amount_minor,
                'status' => $issue->fine->status,
                'assessed_at' => $issue->fine->assessed_at?->toIso8601String(),
            ],
        ];
    }
}
