<?php

/*
 * Nightly backups and clean-up. See docs/BACKUPS.md.
 */
return [
    // Where backups are kept on this server (a disk in config/filesystems.php).
    'disk' => env('BACKUP_DISK', 'backups'),

    // A second copy off this server, e.g. "offsite" (S3-compatible). Leave empty for none.
    'offsite_disk' => env('BACKUP_OFFSITE_DISK'),

    // With a password, backups are encrypted (XChaCha20-Poly1305, key from the password with
    // Argon2id). Keep the password somewhere safe: without it a backup can't be restored.
    'password' => env('BACKUP_PASSWORD'),

    // When the nightly backup runs (server time), and the weekly copy of uploaded files.
    'time' => env('BACKUP_TIME', '02:15'),
    'files_day' => env('BACKUP_FILES_DAY', 'sunday'),

    // How many to keep: the newest of each day, week and month.
    'keep' => [
        'daily' => (int) env('BACKUP_KEEP_DAILY', 7),
        'weekly' => (int) env('BACKUP_KEEP_WEEKLY', 4),
        'monthly' => (int) env('BACKUP_KEEP_MONTHLY', 6),
    ],

    // A warning shows in the Super Admin panel when the last good backup is older than this.
    'warn_after_hours' => (int) env('BACKUP_WARN_AFTER_HOURS', 26),

    // Who is emailed when a backup fails (empty: every Super Admin).
    'notify' => array_filter(explode(',', (string) env('BACKUP_NOTIFY', ''))),

    'cleanup' => [
        'activity_log_days' => (int) env('CLEANUP_ACTIVITY_LOG_DAYS', 730),
        'failed_jobs_days' => 30,
        'finished_batches_days' => 7,
        'unused_images_days' => 2,
    ],
];
