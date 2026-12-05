<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Membership;
use App\Models\Notice;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class NoticeBoardTest extends TestCase
{
    use DatabaseTransactions;

    private Institution $institution;
    private Institution $otherInstitution;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        $this->createFixtures();
    }

    public function test_admin_can_create_publish_update_and_list_notices(): void
    {
        $token = $this->admin->createToken('notice-admin')->plainTextToken;
        $created = $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/notices', [
                'title' => 'Emergency closure',
                'body' => 'The institution will close at 2 PM.',
                'audience' => 'all',
                'priority' => 'emergency',
                'status' => 'published',
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Emergency closure');

        $noticeId = $created->json('data.id');
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->patchJson("/api/v1/notices/{$noticeId}", [
                'priority' => 'important',
                'expires_at' => '2030-01-01T00:00:00Z',
            ])
            ->assertOk()
            ->assertJsonPath('data.priority', 'important');

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/notices')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_cross_tenant_notice_is_not_visible_and_feed_is_role_filtered(): void
    {
        $token = $this->admin->createToken('notice-admin')->plainTextToken;
        $foreign = Notice::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->otherInstitution->id,
            'title' => 'Foreign secret',
            'body' => 'Institution B only',
            'audience' => 'all',
            'priority' => 'normal',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson("/api/v1/notices/{$foreign->public_id}")
            ->assertNotFound();

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/notices/feed')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_student_can_read_allowed_feed_and_mark_notice_read(): void
    {
        Notice::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'title' => 'Student notice',
            'body' => 'A class schedule update.',
            'audience' => 'students',
            'priority' => 'important',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $student = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Notice Student',
            'email' => 'notice-student@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $role = Role::query()->where('institution_id', $this->institution->id)->where('slug', 'student')->firstOrFail();
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'user_id' => $student->id,
            'status' => 'active',
        ]);
        $membership->roles()->attach($role->id, ['institution_id' => $this->institution->id]);
        $studentToken = $student->createToken('student-notice')->plainTextToken;

        $feed = $this->withToken($studentToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/notices/feed')
            ->assertOk();
        $feed->assertJsonCount(1, 'data');
        $noticeId = $feed->json('data.0.id');

        $this->withToken($studentToken)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson("/api/v1/notices/{$noticeId}/read")
            ->assertOk()
            ->assertJsonPath('data.notice_id', $noticeId);
    }

    private function createFixtures(): void
    {
        $this->admin = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Notice Admin',
            'email' => 'notice-admin@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $this->institution = Institution::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Notice Institution',
            'slug' => 'notice-institution',
            'institution_type' => 'school',
            'status' => 'active',
            'created_by' => $this->admin->id,
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
        $this->otherInstitution = Institution::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Other Notice Institution',
            'slug' => 'other-notice-institution',
            'institution_type' => 'school',
            'status' => 'active',
            'created_by' => $this->admin->id,
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
        $this->seed(DatabaseSeeder::class);

        foreach ([$this->institution, $this->otherInstitution] as $institution) {
            $adminRole = Role::query()->where('institution_id', $institution->id)->where('slug', 'institution_admin')->firstOrFail();
            $membership = Membership::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'user_id' => $this->admin->id,
                'status' => 'active',
            ]);
            $membership->roles()->attach($adminRole->id, ['institution_id' => $institution->id]);
        }
    }
}
