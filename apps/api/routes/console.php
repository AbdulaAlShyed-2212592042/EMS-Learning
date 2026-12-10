<?php

use App\Models\AuditEvent;
use App\Models\Role;
use App\Models\Institution;
use App\Models\InstitutionSubscription;
use App\Models\User;
use App\Services\FinanceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\Console\Command\Command;

Artisan::command('about:ems', function (): void {
    $this->line('EMS API foundation is installed.');
})->purpose('Display the EMS API foundation status');

Artisan::command('ems:grant-super-admin {email} {--confirm}', function (): int {
    if (! $this->option('confirm')) {
        $this->error('Pass --confirm to grant platform Super Admin access.');

        return Command::FAILURE;
    }

    $user = User::query()->where('email', Str::lower(trim($this->argument('email'))))->first();
    $role = Role::query()->whereNull('institution_id')->where('slug', 'super_admin')->first();

    if ($user === null || $role === null) {
        $this->error('User or seeded Super Admin role was not found.');

        return Command::FAILURE;
    }

    $user->platformRoles()->syncWithoutDetaching([$role->id]);
    AuditEvent::query()->create([
        'action' => 'platform.super_admin_granted',
        'subject_type' => User::class,
        'subject_id' => (string) $user->id,
        'context' => ['target_user_id' => $user->id, 'assigned_by' => 'console'],
    ]);

    $this->info('Platform Super Admin access granted.');

    return Command::SUCCESS;
})->purpose('Grant platform Super Admin access to an existing account');

Artisan::command('finance:generate-monthly-invoices {--period=}', function (FinanceService $finance): int {
    $period = $this->option('period') ?: now()->format('Y-m');
    $request = Request::create('/internal/finance/monthly-invoices', 'POST');
    $created = 0;
    foreach (Institution::query()->where('status', 'active')->cursor() as $institution) {
        $result = $finance->generateMonthly($institution, null, $period, $request);
        $created += $result['created'];
    }

    $this->info("Generated {$created} monthly invoice(s) for {$period}.");

    return Command::SUCCESS;
})->purpose('Generate monthly invoices for active institutions');

Artisan::command('finance:apply-late-fees', function (FinanceService $finance): int {
    $request = Request::create('/internal/finance/late-fees', 'POST');
    $applied = 0;
    foreach (Institution::query()->where('status', 'active')->cursor() as $institution) {
        $applied += $finance->applyLateFees($institution, CarbonImmutable::today(), $request);
    }

    $this->info("Applied late fees to {$applied} invoice(s).");

    return Command::SUCCESS;
})->purpose('Apply each eligible fixed late fee once');

Artisan::command('subscriptions:update-states', function (): int {
    $today = CarbonImmutable::today();
    $changed = 0;

    foreach (InstitutionSubscription::query()->with(['institution', 'plan'])->cursor() as $subscription) {
        $originalStatus = $subscription->status;
        $originalReadOnly = $subscription->read_only;
        $graceEndsOn = $subscription->grace_ends_on;

        if (in_array($subscription->status, ['trial', 'active'], true)
            && $subscription->ends_on !== null
            && $subscription->ends_on->lt($today)) {
            if ($graceEndsOn === null) {
                $graceDays = $subscription->plan?->grace_days ?? 7;
                $graceEndsOn = $subscription->ends_on->copy()->addDays($graceDays);
                $subscription->grace_ends_on = $graceEndsOn;
            }
            $subscription->status = $today->lte($graceEndsOn) ? 'grace' : 'expired';
            $subscription->read_only = $subscription->status === 'expired';
        } elseif ($subscription->status === 'grace'
            && $subscription->grace_ends_on !== null
            && $subscription->grace_ends_on->lt($today)) {
            $subscription->status = 'expired';
            $subscription->read_only = true;
        } elseif ($subscription->status === 'cancelled') {
            $subscription->read_only = true;
        }

        if ($subscription->status !== $originalStatus
            || $subscription->read_only !== $originalReadOnly
            || $subscription->isDirty('grace_ends_on')) {
            $subscription->save();
            $changed++;
            AuditEvent::query()->create([
                'institution_id' => $subscription->institution_id,
                'action' => 'subscription.state_updated',
                'subject_type' => InstitutionSubscription::class,
                'subject_id' => (string) $subscription->id,
                'context' => [
                    'status_from' => $originalStatus,
                    'status_to' => $subscription->status,
                    'read_only' => $subscription->read_only,
                    'source' => 'scheduled_transition',
                ],
                'occurred_at' => now(),
            ]);
        }
    }

    $this->info("Updated {$changed} subscription state(s).");

    return Command::SUCCESS;
})->purpose('Apply trial and subscription grace/expiry state transitions');

Schedule::command('finance:generate-monthly-invoices')->monthlyOn(1, '01:00')->withoutOverlapping();
Schedule::command('finance:apply-late-fees')->dailyAt('01:15')->withoutOverlapping();
Schedule::command('subscriptions:update-states')->dailyAt('00:30')->withoutOverlapping();
