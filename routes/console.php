<?php

use App\Models\PlatformUser;
use App\Models\Setting;
use App\Services\Backups\BackupRunner;
use App\Services\BillingReminders;
use App\Services\Maintenance\Cleanup;
use App\Services\SubscriptionManager;
use App\Support\BackupCipher;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('skooline:create-admin {email} {--name=Super Admin}', function (string $email) {
    $password = $this->secret('Password (min 10 characters)');

    $validator = Validator::make(['email' => $email, 'password' => $password], [
        'email' => ['required', 'email', 'unique:platform_users,email'],
        'password' => ['required', 'min:10'],
    ]);

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    PlatformUser::create([
        'name' => $this->option('name'),
        'email' => strtolower($email),
        'password' => $password,
        'role' => 'super_admin',
    ]);

    $this->info("Super Admin {$email} created.");
})->purpose('Create an AivraSol Super Admin account');

Artisan::command('skooline:expire-subscriptions', function (SubscriptionManager $manager) {
    $count = $manager->expireOverdue();

    $this->info("{$count} school(s) moved to expired.");
})->purpose('Expire schools whose trial or subscription (plus grace period) has ended');

Artisan::command('skooline:send-reminders', function (BillingReminders $reminders) {
    $sent = $reminders->send();

    $this->info("{$sent['expiry']} expiry reminder(s) and {$sent['unpaid']} unpaid-invoice reminder(s) sent.");
})->purpose('Email schools about trials/subscriptions ending soon and unpaid invoices');

Artisan::command('skooline:backup {--files : Back up uploaded files instead of the database}', function (BackupRunner $runner) {
    $run = $runner->run($this->option('files') ? 'files' : 'database', 'manual');
    if ($run->status !== 'ok') {
        $this->error('Backup failed: '.$run->error);

        return 1;
    }
    $this->info("Saved {$run->filename} ({$run->sizeLabel()}) on \"{$run->disk}\"".($run->encrypted ? ', encrypted' : ', NOT encrypted (set BACKUP_PASSWORD)').'.');
    $run->offsite === 'ok' && $this->info('Copied off the server.');
    $run->offsite === 'failed' && $this->warn($run->error);
    $run->offsite === null && $this->warn('No off-server copy: set BACKUP_OFFSITE_DISK (see docs/BACKUPS.md).');
})->purpose('Back up the database (or uploaded files) now');

Artisan::command('skooline:backup-decrypt {file : An encrypted backup (.enc)} {--out= : Where to write it (default: the same name without .enc)}', function (string $file) {
    $out = $this->option('out') ?: preg_replace('/\.enc$/', '', $file);
    if ($out === $file) {
        $this->error('Give --out, the file name has no .enc ending.');

        return 1;
    }
    $password = (string) (config('backup.password') ?: $this->secret('Backup password'));
    try {
        BackupCipher::decrypt($file, $out, $password);
    } catch (RuntimeException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info("Written to {$out}. Import it into an empty database (phpMyAdmin → Import, or: gunzip < file | mysql dbname).");
})->purpose('Decrypt a backup so it can be restored');

Artisan::command('skooline:cleanup {--dry-run : Only count what would be removed}', function (Cleanup $cleanup) {
    $done = $cleanup->run((bool) $this->option('dry-run'));
    $this->table(['What', $this->option('dry-run') ? 'Would remove' : 'Removed'], collect($done)->map(fn ($n, $what) => [$what, $n])->values()->all());
})->purpose('Remove old logs, expired links and sessions, and unused pictures');

// Runs from the single cron entry: * * * * * php artisan schedule:run
Schedule::call(fn (SubscriptionManager $manager) => $manager->expireOverdue())
    ->name('skooline:expire-subscriptions')
    ->dailyAt('00:10');

Schedule::call(fn (BillingReminders $reminders) => $reminders->send())
    ->name('skooline:send-reminders')
    ->dailyAt('08:00');

// Shared hosting has no long-running queue worker: drain the database queue every minute.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping();

// Nightly backup of the database; uploaded files once a week; clean-up after the backup.
Schedule::call(fn (BackupRunner $runner) => $runner->run('database'))
    ->name('skooline:backup')
    ->dailyAt(config('backup.time'))
    ->withoutOverlapping(180);

Schedule::call(fn (BackupRunner $runner) => $runner->run('files'))
    ->name('skooline:backup-files')
    ->weeklyOn(['sunday' => 0, 'monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6][strtolower(config('backup.files_day'))] ?? 0, '03:00')
    ->withoutOverlapping(180);

Schedule::call(function (Cleanup $cleanup) {
    Setting::put(['maintenance_last_cleanup' => ['at' => now()->toIso8601String(), 'removed' => $cleanup->run()]]);
})->name('skooline:cleanup')->dailyAt('04:10')->withoutOverlapping(60);
