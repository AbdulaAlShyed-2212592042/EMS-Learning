<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\LibraryBook;
use App\Models\LibraryBookCopy;
use App\Models\LibraryCard;
use App\Models\LibraryIssue;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class LibraryManagementTest extends TestCase
{
    use DatabaseTransactions;

    private Institution $institution;
    private Institution $otherInstitution;
    private User $admin;
    private string $token;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        $this->createFixtures();
    }

    public function test_issue_return_assesses_a_single_overdue_fine_and_preserves_history(): void
    {
        $this->travelTo(now()->startOfDay());
        $category = $this->tenantRequest()->postJson('/api/v1/library/categories', [
            'name' => 'Science',
        ])->assertCreated()->json('data');
        $book = $this->tenantRequest()->postJson('/api/v1/library/books', [
            'title' => 'Physics',
            'category_public_id' => $category['public_id'],
            'total_copies' => 1,
            'late_fee_per_day_minor' => 25,
        ])->assertCreated()->json('data');
        $card = $this->tenantRequest()->postJson('/api/v1/library/cards', [
            'student_public_id' => $this->student->public_id,
        ])->assertCreated()->json('data');

        $issue = $this->tenantRequest()->postJson('/api/v1/library/issues', [
            'card_public_id' => $card['public_id'],
            'copy_public_id' => $book['available_copy_ids'][0]['public_id'],
            'due_on' => now()->addDay()->toDateString(),
        ])->assertCreated()->json('data');
        $this->tenantRequest()->postJson('/api/v1/library/issues', [
            'card_public_id' => $card['public_id'],
            'copy_public_id' => $book['available_copy_ids'][0]['public_id'],
            'due_on' => now()->addDay()->toDateString(),
        ])->assertConflict();

        $this->travelTo(now()->addDays(4));
        $returned = $this->tenantRequest()->postJson("/api/v1/library/issues/{$issue['public_id']}/return")
            ->assertOk()->json('data');
        $this->assertSame('returned', $returned['status']);
        $this->assertSame(3, $returned['fine']['late_days']);
        $this->assertSame(75, $returned['fine']['amount_minor']);
        $this->tenantRequest()->postJson("/api/v1/library/issues/{$issue['public_id']}/return")
            ->assertConflict();

        $this->assertDatabaseCount('library_fines', 1);
        $this->assertDatabaseHas('library_books', [
            'public_id' => $book['public_id'],
            'available_copies' => 1,
            'issued_copies' => 0,
            'total_copies' => 1,
        ]);
        $this->assertDatabaseHas('audit_events', ['action' => 'library.fine.assessed']);
        $this->assertDatabaseHas('audit_events', ['action' => 'library.issue.returned']);
        $this->assertNotNull(DB::table('library_issues')->where('public_id', $issue['public_id'])->value('returned_at'));

        $issueModel = LibraryIssue::query()->where('public_id', $issue['public_id'])->firstOrFail();
        try {
            $issueModel->forceFill(['due_on' => now()->addDays(30)->toDateString()])->save();
            $this->fail('A returned issue must remain immutable.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertTrue(true);
        }
    }

    public function test_cross_tenant_records_are_hidden_and_suspended_cards_cannot_borrow(): void
    {
        $foreignStudent = $this->createStudent($this->otherInstitution, 'Foreign Student');
        $foreignCard = LibraryCard::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->otherInstitution->id,
            'student_id' => $foreignStudent->id,
            'card_number' => 'FOREIGN-1',
            'status' => 'active',
        ]);
        $foreignBook = LibraryBook::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->otherInstitution->id,
            'title' => 'Foreign book',
            'total_copies' => 1,
            'available_copies' => 1,
            'issued_copies' => 0,
            'late_fee_per_day_minor' => 0,
        ]);
        $foreignCopy = LibraryBookCopy::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->otherInstitution->id,
            'book_id' => $foreignBook->id,
            'copy_number' => '1',
            'status' => 'available',
        ]);
        $this->tenantRequest()->getJson('/api/v1/library/cards')
            ->assertOk()->assertJsonCount(0, 'data');
        $this->tenantRequest()->postJson('/api/v1/library/cards', [
            'student_public_id' => $foreignStudent->public_id,
        ])->assertNotFound();
        $this->tenantRequest()->postJson('/api/v1/library/issues', [
            'card_public_id' => $foreignCard->public_id,
            'copy_public_id' => $foreignCopy->public_id,
            'due_on' => now()->addDay()->toDateString(),
        ])->assertNotFound();

        $book = $this->tenantRequest()->postJson('/api/v1/library/books', [
            'title' => 'Borrowing test',
            'total_copies' => 1,
        ])->assertCreated()->json('data');
        $card = $this->tenantRequest()->postJson('/api/v1/library/cards', [
            'student_public_id' => $this->student->public_id,
        ])->assertCreated()->json('data');
        $this->tenantRequest()->postJson('/api/v1/library/issues', [
            'card_public_id' => $card['public_id'],
            'copy_public_id' => $foreignCopy->public_id,
            'due_on' => now()->addDay()->toDateString(),
        ])->assertNotFound();
        $this->tenantRequest()->patchJson("/api/v1/library/cards/{$card['public_id']}", [
            'status' => 'suspended',
        ])->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->tenantRequest()->postJson('/api/v1/library/issues', [
            'card_public_id' => $card['public_id'],
            'copy_public_id' => $book['available_copy_ids'][0]['public_id'],
            'due_on' => now()->addDay()->toDateString(),
        ])->assertUnprocessable();

        $this->assertDatabaseHas('library_cards', ['id' => $foreignCard->id, 'status' => 'active']);
        $this->assertDatabaseCount('library_issues', 0);
    }

    public function test_library_routes_require_the_library_permission(): void
    {
        $teacher = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Library Teacher',
            'email' => 'library-teacher@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $teacher->id,
            'status' => 'active',
        ]);
        $role = Role::query()->where('institution_id', $this->institution->id)
            ->where('slug', 'teacher')->firstOrFail();
        $membership->roles()->attach($role->id, ['institution_id' => $this->institution->id]);

        $this->withToken($teacher->createToken('teacher')->plainTextToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/library/books')
            ->assertForbidden();
    }

    private function createFixtures(): void
    {
        $this->admin = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Library Admin',
            'email' => 'library-admin@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $this->institution = $this->createInstitution('Library Institution', 'library-institution');
        $this->otherInstitution = $this->createInstitution('Other Library', 'other-library');
        $this->seed(DatabaseSeeder::class);
        $role = Role::query()->where('institution_id', $this->institution->id)
            ->where('slug', 'institution_admin')->firstOrFail();
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $this->admin->id,
            'status' => 'active',
        ]);
        $membership->roles()->attach($role->id, ['institution_id' => $this->institution->id]);
        $this->token = $this->admin->createToken('library-admin')->plainTextToken;
        $this->student = $this->createStudent($this->institution, 'Library Student');
    }

    private function createInstitution(string $name, string $slug): Institution
    {
        return Institution::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => $name,
            'slug' => $slug,
            'institution_type' => 'school',
            'status' => 'active',
            'created_by' => $this->admin->id,
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
    }

    private function createStudent(Institution $institution, string $name): Student
    {
        return Student::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'student_number' => 'STU-'.Str::upper(Str::random(8)),
            'full_name' => $name,
            'gender' => 'other',
            'date_of_birth' => '2012-01-01',
            'status' => 'admitted',
            'admitted_at' => now(),
        ]);
    }

    private function tenantRequest()
    {
        return $this->withToken($this->token)->withHeader('X-Institution-ID', $this->institution->public_id);
    }
}
