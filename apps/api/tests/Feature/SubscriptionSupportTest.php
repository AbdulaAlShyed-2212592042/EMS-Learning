<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\InstitutionSubscription;
use App\Models\SubscriptionPlan;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SubscriptionSupportTest extends TestCase
{
    use DatabaseTransactions;

    private Institution $institution;
    private User $admin;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed(DatabaseSeeder::class);
        $this->createFixtures();
    }

    public function test_super_admin_can_manage_plans_subscriptions_usage_and_support(): void
    {
        $superAdmin = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'EMS Super Admin',
            'email' => 'ems-super-admin-' . Str::random(6) . '@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $superRole = Role::query()->whereNull('institution_id')->where('slug', 'super_admin')->firstOrFail();
        $superAdmin->platformRoles()->attach($superRole);
        app('auth')->forgetGuards();
        $platformToken = $superAdmin->createToken('super-admin')->plainTextToken;

        $plan = $this->withToken($platformToken)
            ->postJson('/api/v1/platform/plans', [
                'code' => 'business-' . Str::lower(Str::random(6)),
                'name' => 'Business',
                'price_minor' => 250000,
                'billing_period' => 'monthly',
                'trial_days' => 30,
                'grace_days' => 10,
                'student_limit' => 5000,
                'staff_limit' => 500,
            ])
            ->assertCreated()
            ->json('data');

        $this->withToken($platformToken)
            ->patchJson("/api/v1/platform/institutions/{$this->institution->public_id}/subscription", [
                'plan_public_id' => $plan['public_id'],
                'status' => 'active',
                'starts_on' => today()->toDateString(),
                'ends_on' => today()->addYear()->toDateString(),
                'auto_renew' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.plan.public_id', $plan['public_id']);

        $this->withToken($platformToken)
            ->getJson("/api/v1/platform/institutions/{$this->institution->public_id}/usage")
            ->assertOk()
            ->assertJsonPath('data.institution_id', $this->institution->public_id)
            ->assertJsonPath('data.subscription_status', 'active');

        $this->withToken($platformToken)
            ->getJson('/api/v1/platform/report')
            ->assertOk()
            ->assertJsonPath('data.institutions.total', 1)
            ->assertJsonPath('data.subscriptions.total', 1)
            ->assertJsonPath('data.users.students', 0)
            ->assertJsonPath('data.support.open_tickets', 0);

        $this->withToken($platformToken)
            ->getJson('/api/v1/platform/settings')
            ->assertOk()
            ->assertJsonFragment(['key' => 'platform_name', 'value' => 'Education Management System']);

        $this->withToken($platformToken)
            ->patchJson('/api/v1/platform/settings', [
                'platform_name' => 'EMS Bangladesh',
                'support_email' => 'support@example.test',
                'default_trial_days' => 21,
                'default_grace_days' => 10,
            ])
            ->assertOk()
            ->assertJsonFragment(['key' => 'platform_name', 'value' => 'EMS Bangladesh'])
            ->assertJsonFragment(['key' => 'support_email', 'value' => 'support@example.test']);

        app('auth')->forgetGuards();
        $ticketResponse = $this->withToken($this->token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->postJson('/api/v1/support/tickets', [
                'subject' => 'Billing question',
                'category' => 'billing',
                'priority' => 'high',
                'message' => 'Please explain the invoice charge.',
            ]);
        $ticketResponse->assertCreated();

        app('auth')->forgetGuards();
        $this->withToken($platformToken)
            ->getJson('/api/v1/platform/support/tickets')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');

        $ticket = $this->withToken($platformToken)
            ->getJson('/api/v1/platform/support/tickets')
            ->json('data.data.0');
        $this->withToken($platformToken)
            ->postJson("/api/v1/platform/support/tickets/{$ticket['public_id']}/messages", [
                'message' => 'The billing team has reviewed this request.',
                'status' => 'resolved',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('institution_subscriptions', [
            'institution_id' => $this->institution->id,
            'status' => 'active',
            'auto_renew' => true,
        ]);
        $this->assertDatabaseHas('support_tickets', [
            'institution_id' => $this->institution->id,
            'subject' => 'Billing question',
            'status' => 'resolved',
        ]);
    }

    public function test_expired_subscription_puts_institution_in_read_only_mode(): void
    {
        $subscription = InstitutionSubscription::query()
            ->where('institution_id', $this->institution->id)
            ->firstOrFail();
        $subscription->forceFill([
            'status' => 'expired',
            'read_only' => true,
            'ends_on' => today()->subDay(),
            'grace_ends_on' => today()->subDay(),
        ])->save();

        $this->withToken($this->token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->getJson('/api/v1/institution')
            ->assertOk();

        $this->withToken($this->token)
            ->withHeader('X-Institution-ID', $this->institution->public_id)
            ->patchJson('/api/v1/institution', ['name' => 'Read-only Institution'])
            ->assertStatus(423);
    }

    public function test_scheduled_subscription_transition_moves_expired_trial_to_grace_then_expiry(): void
    {
        $subscription = InstitutionSubscription::query()
            ->where('institution_id', $this->institution->id)
            ->firstOrFail();
        $subscription->forceFill([
            'status' => 'trial',
            'read_only' => false,
            'ends_on' => today()->subDay(),
            'grace_ends_on' => null,
        ])->save();

        $this->artisan('subscriptions:update-states')->assertExitCode(0);
        $subscription->refresh();
        $this->assertSame('grace', $subscription->status);
        $this->assertFalse($subscription->read_only);
        $this->assertDatabaseHas('audit_events', [
            'institution_id' => $this->institution->id,
            'action' => 'subscription.state_updated',
        ]);

        $subscription->forceFill([
            'status' => 'grace',
            'read_only' => false,
            'grace_ends_on' => today()->subDay(),
        ])->save();
        $this->artisan('subscriptions:update-states')->assertExitCode(0);
        $subscription->refresh();
        $this->assertSame('expired', $subscription->status);
        $this->assertTrue($subscription->read_only);
    }

    private function createFixtures(): void
    {
        $this->admin = User::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Subscription Admin',
            'email' => 'subscription-admin-' . Str::random(6) . '@example.test',
            'password' => Hash::make('StrongPass1234'),
            'status' => 'active',
        ]);
        $this->institution = Institution::query()->create([
            'public_id' => (string) Str::ulid(),
            'name' => 'Subscription Institution',
            'slug' => 'subscription-' . Str::lower(Str::random(8)),
            'institution_type' => 'school',
            'status' => 'active',
            'created_by' => $this->admin->id,
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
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
        InstitutionSubscription::query()->create([
            'public_id' => (string) Str::ulid(),
            'institution_id' => $this->institution->id,
            'plan_id' => SubscriptionPlan::query()->where('code', 'starter')->value('id'),
            'status' => 'trial',
            'starts_on' => today(),
            'ends_on' => today()->addDays(14),
            'read_only' => false,
            'auto_renew' => false,
        ]);
        $this->token = $this->admin->createToken('subscription-admin')->plainTextToken;
    }
}
