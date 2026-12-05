<?php

use App\Models\AuditEvent;
use App\Models\Role;
use App\Models\Institution;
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

Schedule::command('finance:generate-monthly-invoices')->monthlyOn(1, '01:00')->withoutOverlapping();
Schedule::command('finance:apply-late-fees')->dailyAt('01:15')->withoutOverlapping();
