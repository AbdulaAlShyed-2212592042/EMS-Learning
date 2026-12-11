<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\AcademicYear;
use App\Models\Institution;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use LogicException;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class AuthTenantAccessTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'StrongPass1234';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_registration_creates_a_pending_tenant_and_hashed_admin_account(): void
    {
        $response = $this->registerInstitution('Kazi Education Centre', 'admin@example.test');
        $user = User::query()->where('email', 'admin@example.test')->firstOrFail();
        $institution = Institution::query()->where('public_id', $response['institution_id'])->firstOrFail();
        $membership = Membership::query()
            ->where('institution_id', $institution->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $this->assertNotSame(self::PASSWORD, $user->password);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertSame('pending', $institution->status);
        $this->assertTrue($membership->roles()->where('slug', 'institution_admin')->exists());
        $this->assertDatabaseHas('audit_events', [
            'action' => 'institution.registration_submitted',
            'institution_id' => $institution->id,
        ]);
        $this->assertArrayNotHasKey('access_token', $response);

        $token = $user->createToken('onboarding-test')->plainTextToken;
        $this->withToken($token)
            ->getJson('/api/v1/onboarding/status')
            ->assertOk()
            ->assertJsonPath('data.0.institution.status', 'pending');
        Auth::forgetGuards();
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->getJson('/api/v1/institution')
            ->assertNotFound();
    }

    public function test_protected_routes_reject_requests_without_a_bearer_token(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->getJson('/api/v1/platform/institutions')->assertUnauthorized();
        $this->withHeader('X-Institution-ID', (string) Str::ulid())
            ->getJson('/api/v1/institution')
            ->assertUnauthorized();
    }

    public function test_institution_registration_is_rate_limited(): void
    {
        $this->withMiddleware(ThrottleRequests::class);
        RateLimiter::clear(sha1('|127.0.0.1'));

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson('/api/v1/institutions/register', [])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/institutions/register', [])
            ->assertTooManyRequests();
    }

    public function test_login_me_and_logout_revoke_the_bearer_token(): void
    {
        $this->registerInstitution('North College', 'owner@example.test');

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => ' OWNER@EXAMPLE.TEST ',
            'password' => self::PASSWORD,
            'device_name' => 'acceptance-test',
        ])->assertOk();
        $token = $login->json('data.access_token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'owner@example.test')
            ->assertJsonPath('data.memberships.0.roles.0', 'institution_admin');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        $this->assertNull(PersonalAccessToken::findToken($token));
        Auth::forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->assertDatabaseHas('audit_events', ['action' => 'auth.login']);
        $this->assertDatabaseHas('audit_events', ['action' => 'auth.logout']);
    }

    public function test_invalid_credentials_are_denied_and_recorded_without_issuing_a_token(): void
    {
        $this->registerInstitution('South School', 'principal@example.test');

        $this->postJson('/api/v1/auth/login', [
            'email' => 'principal@example.test',
            'password' => 'incorrect password',
        ])
            ->assertUnauthorized()
            ->assertJsonMissingPath('data.access_token');

        $this->assertDatabaseHas('login_histories', [
            'login_identifier' => 'principal@example.test',
            'succeeded' => false,
        ]);
    }

    public function test_only_platform_super_admin_can_list_and_approve_registrations(): void
    {
        $registration = $this->registerInstitution('Pending Academy', 'pending@example.test');
        $institution = Institution::query()->where('public_id', $registration['institution_id'])->firstOrFail();
        $ordinaryAdmin = User::query()->where('email', 'pending@example.test')->firstOrFail();
        $ordinaryToken = $ordinaryAdmin->createToken('test')->plainTextToken;

        $this->withToken($ordinaryToken)
            ->getJson('/api/v1/platform/institutions')
            ->assertForbidden();
        $this->withToken($ordinaryToken)
            ->postJson("/api/v1/platform/institutions/{$institution->public_id}/approve")
            ->assertForbidden();

        $platformAdmin = $this->makeUser('super-admin@example.test');
        $superAdminRole = Role::query()
            ->whereNull('institution_id')
            ->where('slug', 'super_admin')
            ->firstOrFail();
        $platformAdmin->platformRoles()->attach($superAdminRole);
        $this->assertTrue($platformAdmin->fresh()->hasPlatformPermission('platform.institutions.read'));
        Auth::forgetGuards();
        $platformToken = $platformAdmin->createToken('test')->plainTextToken;

        $this->withToken($platformToken)
            ->getJson('/api/v1/platform/institutions')
            ->assertOk()
            ->assertJsonPath('data.0.id', $institution->public_id);
        $this->withToken($platformToken)
            ->postJson("/api/v1/platform/institutions/{$institution->public_id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('institutions', [
            'id' => $institution->id,
            'status' => 'active',
            'approved_by' => $platformAdmin->id,
        ]);
    }

    public function test_institution_settings_are_tenant_scoped_and_audited(): void
    {
        $registration = $this->registerInstitution('Settings School', 'settings-admin@example.test');
        $institution = Institution::query()->where('public_id', $registration['institution_id'])->firstOrFail();
        $institution->update(['status' => 'active']);
        $admin = User::query()->where('email', 'settings-admin@example.test')->firstOrFail();
        $token = $admin->createToken('settings-test')->plainTextToken;

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->getJson('/api/v1/institution/settings')
            ->assertOk()
            ->assertJsonPath('data.locale', 'en')
            ->assertJsonPath('data.date_format', 'd-m-Y')
            ->assertJsonPath('data.timezone', 'Asia/Dhaka')
            ->assertJsonPath('data.currency', 'BDT')
            ->assertJsonPath('data.id_card_theme', 'emerald')
            ->assertJsonPath('data.id_card_footer', null)
            ->assertJsonPath('data.id_card_layout', 'landscape');

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->patchJson('/api/v1/institution/settings', [
                'locale' => 'bn',
                'date_format' => 'Y-m-d',
                'timezone' => 'Asia/Dhaka',
                'receipt_footer' => 'Thank you',
                'id_card_theme' => 'blue',
                'id_card_footer' => 'Valid for the current academic year',
                'id_card_layout' => 'portrait',
            ])
            ->assertOk()
            ->assertJsonPath('data.locale', 'bn')
            ->assertJsonPath('data.date_format', 'Y-m-d')
            ->assertJsonPath('data.receipt_footer', 'Thank you')
            ->assertJsonPath('data.id_card_theme', 'blue')
            ->assertJsonPath('data.id_card_footer', 'Valid for the current academic year')
            ->assertJsonPath('data.id_card_layout', 'portrait');

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->patchJson('/api/v1/institution/settings', [
                'locale' => 'bn',
                'date_format' => 'Y-m-d',
                'timezone' => 'Asia/Dhaka',
                'receipt_footer' => 'Thank you',
            ])
            ->assertOk()
            ->assertJsonPath('data.id_card_theme', 'blue')
            ->assertJsonPath('data.id_card_footer', 'Valid for the current academic year')
            ->assertJsonPath('data.id_card_layout', 'portrait');

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->patchJson('/api/v1/institution/settings', [
                'locale' => 'bn',
                'date_format' => 'Y-m-d',
                'timezone' => 'Asia/Dhaka',
                'id_card_theme' => 'neon',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_card_theme');

        $this->assertDatabaseHas('institution_settings', [
            'institution_id' => $institution->id,
            'locale' => 'bn',
            'date_format' => 'Y-m-d',
            'currency' => 'BDT',
            'id_card_theme' => 'blue',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'institution_id' => $institution->id,
            'action' => 'institution.settings_updated',
        ]);
    }

    public function test_institution_logo_is_validated_private_and_tenant_scoped(): void
    {
        Storage::fake('private');
        $registration = $this->registerInstitution('Logo School', 'logo-admin@example.test');
        $institution = Institution::query()->where('public_id', $registration['institution_id'])->firstOrFail();
        $institution->update(['status' => 'active']);
        $admin = User::query()->where('email', 'logo-admin@example.test')->firstOrFail();
        $token = $admin->createToken('logo-test')->plainTextToken;

        $logo = UploadedFile::fake()->createWithContent(
            'school-logo.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC'),
        );
        $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->post('/api/v1/institution/logo', ['logo' => $logo])
            ->assertOk()
            ->assertJsonPath('data.logo_available', true);

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->get('/api/v1/institution/logo')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->post('/api/v1/institution/logo', [
                'logo' => UploadedFile::fake()->createWithContent('unsafe.php', '<?php echo "bad";'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('logo');

        $this->assertDatabaseHas('institutions', [
            'id' => $institution->id,
            'logo_original_name' => 'school-logo.png',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'institution_id' => $institution->id,
            'action' => 'institution.logo_uploaded',
        ]);
    }

    public function test_branches_and_academic_calendar_are_tenant_scoped(): void
    {
        $registration = $this->registerInstitution('Branch Campus School', 'branch-admin@example.test');
        $institution = Institution::query()->where('public_id', $registration['institution_id'])->firstOrFail();
        $institution->update(['status' => 'active']);
        $admin = User::query()->where('email', 'branch-admin@example.test')->firstOrFail();
        $token = $admin->createToken('branch-test')->plainTextToken;

        $branch = $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->postJson('/api/v1/institution/branches', [
                'name' => 'Dhaka Campus',
                'code' => 'DK-01',
                'address' => 'Dhaka',
                'phone' => '01700000000',
                'email' => 'dhaka@example.test',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Dhaka Campus')
            ->json('data');

        $year = AcademicYear::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'name' => '2026-2027',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'status' => 'active',
        ]);

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->postJson('/api/v1/institution/academic-calendar', [
                'academic_year_public_id' => $year->public_id,
                'title' => 'Eid holiday',
                'title_bn' => 'ঈদ বন্ধ',
                'starts_on' => '2026-03-20',
                'ends_on' => '2026-03-22',
                'category' => 'holiday',
                'status' => 'published',
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Eid holiday');

        $this->withToken($token)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->getJson('/api/v1/institution/branches-calendar')
            ->assertOk()
            ->assertJsonPath('data.branches.0.name', 'Dhaka Campus')
            ->assertJsonPath('data.holidays.0.title', 'Eid holiday');

        $this->assertDatabaseHas('institution_branches', [
            'institution_id' => $institution->id,
            'public_id' => $branch['id'],
        ]);
        $this->assertDatabaseHas('academic_calendar_holidays', [
            'institution_id' => $institution->id,
            'title' => 'Eid holiday',
        ]);
    }

    public function test_tenant_header_cannot_read_or_change_another_institution(): void
    {
        $first = $this->registerInstitution('First Institution', 'first@example.test');
        $second = $this->registerInstitution('Second Institution', 'second@example.test');
        $institutionA = Institution::query()->where('public_id', $first['institution_id'])->firstOrFail();
        $institutionB = Institution::query()->where('public_id', $second['institution_id'])->firstOrFail();
        $institutionA->update(['status' => 'active']);
        $institutionB->update(['status' => 'active']);
        $adminA = User::query()->where('email', 'first@example.test')->firstOrFail();
        $tokenA = $adminA->createToken('tenant-test')->plainTextToken;

        $this->withToken($tokenA)
            ->withHeader('X-Institution-ID', $institutionA->public_id)
            ->patchJson('/api/v1/institution', ['name' => 'Updated First Institution'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated First Institution');

        $this->withToken($tokenA)
            ->withHeader('X-Institution-ID', $institutionA->public_id)
            ->getJson('/api/v1/institution/members')
            ->assertOk()
            ->assertJsonPath('data.0.user.email', 'first@example.test');

        $this->withToken($tokenA)
            ->withHeader('X-Institution-ID', $institutionA->public_id)
            ->getJson('/api/v1/institution')
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated First Institution');
        $this->withToken($tokenA)
            ->withHeader('X-Institution-ID', $institutionA->public_id)
            ->getJson('/api/v1/institution/dashboard')
            ->assertOk()
            ->assertJsonPath('data.institution.name', 'Updated First Institution')
            ->assertJsonPath('data.counts.students', 0)
            ->assertJsonPath('data.counts.employees', 0)
            ->assertJsonPath('data.attendance_today.students.total', 0)
            ->assertJsonPath('data.finance.currency', 'BDT');

        $this->withToken($tokenA)
            ->withHeader('X-Institution-ID', $institutionB->public_id)
            ->getJson('/api/v1/institution')
            ->assertNotFound();

        $this->withToken($tokenA)
            ->withHeader('X-Institution-ID', $institutionB->public_id)
            ->patchJson('/api/v1/institution', ['name' => 'Compromised Name'])
            ->assertNotFound();

        $this->assertDatabaseHas('institutions', [
            'id' => $institutionB->id,
            'name' => 'Second Institution',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'action' => 'institution.profile_updated',
            'institution_id' => $institutionA->id,
            'user_id' => $adminA->id,
        ]);
    }

    public function test_audit_events_cannot_be_updated_or_deleted_through_eloquent(): void
    {
        $this->registerInstitution('Audited School', 'audit@example.test');
        $event = AuditEvent::query()
            ->where('action', 'institution.registration_submitted')
            ->firstOrFail();

        try {
            $event->update(['action' => 'rewritten']);
            $this->fail('Audit event updates should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Audit events are append-only.', $exception->getMessage());
        }

        try {
            $event->delete();
            $this->fail('Audit event deletion should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Audit events are append-only.', $exception->getMessage());
        }

        $this->assertDatabaseHas('audit_events', [
            'id' => $event->id,
            'action' => 'institution.registration_submitted',
        ]);
    }

    public function test_role_permissions_are_enforced_on_tenant_reads_and_writes(): void
    {
        $registration = $this->registerInstitution('Role Test School', 'admin-role@example.test');
        $institution = Institution::query()->where('public_id', $registration['institution_id'])->firstOrFail();
        $institution->update(['status' => 'active']);
        $teacher = $this->makeUser('teacher@example.test');
        $membership = Membership::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $institution->id,
            'user_id' => $teacher->id,
            'status' => 'active',
        ]);
        $teacherRole = Role::query()
            ->where('institution_id', $institution->id)
            ->where('slug', 'teacher')
            ->firstOrFail();
        $membership->roles()->attach($teacherRole, ['institution_id' => $institution->id]);
        $teacherToken = $teacher->createToken('teacher-test')->plainTextToken;

        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->getJson('/api/v1/institution')
            ->assertOk();
        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->getJson('/api/v1/institution/members')
            ->assertForbidden();
        $this->withToken($teacherToken)
            ->withHeader('X-Institution-ID', $institution->public_id)
            ->patchJson('/api/v1/institution', ['name' => 'Unauthorized Change'])
            ->assertForbidden();

        $this->assertDatabaseHas('institutions', [
            'id' => $institution->id,
            'name' => 'Role Test School',
        ]);
    }

    public function test_database_rejects_assigning_a_role_from_another_tenant(): void
    {
        $first = $this->registerInstitution('Tenant One', 'tenant-one@example.test');
        $second = $this->registerInstitution('Tenant Two', 'tenant-two@example.test');
        $institutionA = Institution::query()->where('public_id', $first['institution_id'])->firstOrFail();
        $institutionB = Institution::query()->where('public_id', $second['institution_id'])->firstOrFail();
        $membershipA = Membership::query()->where('institution_id', $institutionA->id)->firstOrFail();
        $roleB = Role::query()
            ->where('institution_id', $institutionB->id)
            ->where('slug', 'teacher')
            ->firstOrFail();

        $this->expectException(QueryException::class);
        DB::table('membership_roles')->insert([
            'membership_id' => $membershipA->id,
            'institution_id' => $institutionA->id,
            'role_id' => $roleB->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function registerInstitution(string $name, string $email): array
    {
        $response = $this->postJson('/api/v1/institutions/register', [
            'institution_name' => $name,
            'institution_type' => 'school',
            'admin_name' => 'Test Administrator',
            'admin_email' => $email,
            'admin_password' => self::PASSWORD,
            'admin_password_confirmation' => self::PASSWORD,
        ])->assertCreated();

        return [
            'institution_id' => $response->json('data.institution.id'),
        ];
    }

    private function makeUser(string $email): User
    {
        return User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Test User',
            'email' => $email,
            'password' => Hash::make(self::PASSWORD),
            'status' => 'active',
        ]);
    }
}
