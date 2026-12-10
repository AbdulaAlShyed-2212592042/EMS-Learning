<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->unsignedBigInteger('price_minor')->default(0);
            $table->string('currency', 3)->default('BDT');
            $table->string('billing_period', 20)->default('monthly');
            $table->unsignedSmallInteger('trial_days')->default(14);
            $table->unsignedSmallInteger('grace_days')->default(7);
            $table->unsignedSmallInteger('student_limit')->nullable();
            $table->unsignedSmallInteger('staff_limit')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_values_check CHECK (currency = 'BDT' AND billing_period IN ('monthly','annual') AND trial_days <= 365 AND grace_days <= 365)");

        Schema::create('institution_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('subscription_plans')->restrictOnDelete();
            $table->string('status', 30);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->date('grace_ends_on')->nullable();
            $table->boolean('read_only')->default(false);
            $table->boolean('auto_renew')->default(false);
            $table->timestampsTz();
            $table->index(['status', 'ends_on']);
        });
        DB::statement("ALTER TABLE institution_subscriptions ADD CONSTRAINT institution_subscriptions_values_check CHECK (status IN ('trial','active','grace','expired','cancelled') AND (ends_on IS NULL OR grace_ends_on IS NULL OR grace_ends_on >= ends_on))");

        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('subject', 180);
            $table->string('category', 30);
            $table->string('priority', 20)->default('normal');
            $table->string('status', 20)->default('open');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index(['institution_id', 'status', 'created_at']);
        });
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_values_check CHECK (category IN ('account','billing','technical','data','other') AND priority IN ('low','normal','high','urgent') AND status IN ('open','pending','resolved','closed'))");

        Schema::create('support_ticket_messages', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('ticket_id');
            $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('message');
            $table->timestampsTz();
            $table->foreign('ticket_id')->references('id')->on('support_tickets')->cascadeOnDelete();
            $table->index(['ticket_id', 'created_at']);
        });

        $this->seedPermissions();
        $this->seedDefaultPlan();
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('slug', [
            'platform.plans.manage', 'platform.subscriptions.manage',
            'platform.support.manage', 'platform.usage.read',
        ])->pluck('id');
        if ($permissionIds->isNotEmpty()) DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('slug', [
            'platform.plans.manage', 'platform.subscriptions.manage',
            'platform.support.manage', 'platform.usage.read',
        ])->delete();
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('institution_subscriptions');
        Schema::dropIfExists('subscription_plans');
    }

    private function seedPermissions(): void
    {
        $now = now();
        foreach ([
            'platform.plans.manage' => ['Subscription plans: manage', 'Create and manage platform subscription plans.'],
            'platform.subscriptions.manage' => ['Subscriptions: manage', 'Manage institution subscriptions, trials, grace and read-only mode.'],
            'platform.support.manage' => ['Support: manage', 'View and resolve platform support tickets.'],
            'platform.usage.read' => ['Usage: view', 'View institution usage and capacity summaries.'],
        ] as $slug => [$name, $description]) {
            DB::table('permissions')->updateOrInsert(
                ['slug' => $slug],
                ['name' => $name, 'description' => $description, 'created_at' => $now, 'updated_at' => $now],
            );
        }

        foreach (DB::table('roles')->whereNull('institution_id')->where('slug', 'super_admin')->get() as $role) {
            foreach (DB::table('permissions')->whereIn('slug', [
                'platform.plans.manage', 'platform.subscriptions.manage',
                'platform.support.manage', 'platform.usage.read',
            ])->get() as $permission) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $role->id,
                    'permission_id' => $permission->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    private function seedDefaultPlan(): void
    {
        $now = now();
        DB::table('subscription_plans')->updateOrInsert(
            ['code' => 'starter'],
            [
                'public_id' => (string) Str::ulid(),
                'name' => 'Starter',
                'price_minor' => 0,
                'currency' => 'BDT',
                'billing_period' => 'monthly',
                'trial_days' => 14,
                'grace_days' => 7,
                'student_limit' => 500,
                'staff_limit' => 100,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
        $planId = DB::table('subscription_plans')->where('code', 'starter')->value('id');
        foreach (DB::table('institutions')->select('id', 'created_at')->get() as $institution) {
            DB::table('institution_subscriptions')->updateOrInsert(
                ['institution_id' => $institution->id],
                [
                    'public_id' => (string) Str::ulid(),
                    'plan_id' => $planId,
                    'status' => 'trial',
                    'starts_on' => $institution->created_at->toDateString(),
                    'ends_on' => now()->addDays(14)->toDateString(),
                    'grace_ends_on' => null,
                    'read_only' => false,
                    'auto_renew' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }
};
