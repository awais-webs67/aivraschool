<?php

namespace App\Services\Backups;

use App\Models\BackupRun;
use App\Models\PlatformUser;
use App\Support\BackupCipher;
use App\Support\DatabaseBackup;
use FilesystemIterator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Makes a backup, checks it can be read back, encrypts it (when a password is set), keeps it on
 * the backups disk and copies it off the server, removes old ones by the keep rules, and emails
 * the Super Admins when anything fails. Every run is recorded in backup_runs.
 */
class BackupRunner
{
    /** @param  'database'|'files'  $kind */
    public function run(string $kind = 'database', string $trigger = 'schedule', ?int $startedBy = null): BackupRun
    {
        if (! Schema::hasTable('backup_runs')) {
            throw new RuntimeException('Run the database updates first (Super Admin → System → Run updates, or php artisan migrate).');
        }

        $lock = Cache::lock('backup-running', 3 * 3600);
        if (! $lock->get()) {
            throw new RuntimeException('Another backup is running. Try again in a few minutes.');
        }

        @set_time_limit(0);
        $run = BackupRun::create(['kind' => $kind, 'trigger' => $trigger, 'status' => 'running', 'started_by' => $startedBy, 'started_at' => now()]);
        $tmpDir = storage_path('app/backup-tmp');
        @mkdir($tmpDir, 0700, true);
        $stamp = now()->format('Y-m-d-His');
        $plain = $tmpDir.'/'.($kind === 'files' ? "aivrasol-files-{$stamp}.zip" : "aivrasol-db-{$stamp}.sql.gz");
        $final = $plain;

        try {
            $details = $kind === 'files' ? $this->writeFiles($plain) : ['rows' => DatabaseBackup::write($plain)];
            $ok = $kind === 'files' ? $this->verifyZip($plain) : DatabaseBackup::verify($plain);
            if (! $ok) {
                throw new RuntimeException('The backup could not be read back after writing it.');
            }

            $password = (string) config('backup.password');
            if ($password !== '') {
                $final = $plain.'.enc';
                BackupCipher::encrypt($plain, $final, $password);
                @unlink($plain);
            }

            $name = basename($final);
            $disk = config('backup.disk');
            $this->put($disk, $name, $final);
            $run->fill([
                'status' => 'ok', 'filename' => $name, 'disk' => $disk, 'encrypted' => $password !== '',
                'size' => filesize($final), 'sha256' => hash_file('sha256', $final), 'details' => $details,
            ]);

            if ($offsite = config('backup.offsite_disk')) {
                try {
                    $this->put($offsite, $name, $final);
                    $run->offsite = 'ok';
                } catch (Throwable $e) {
                    report($e);
                    $run->offsite = 'failed';
                    $run->error = 'Saved on this server, but the off-server copy failed: '.$e->getMessage();
                }
            }

            $run->finished_at = now();
            $run->save();
            $this->prune($kind);
        } catch (Throwable $e) {
            report($e);
            $run->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000), 'finished_at' => now()])->save();
        } finally {
            @unlink($plain);
            @unlink($plain.'.enc');
            $lock->release();
        }

        if ($run->status === 'failed' || $run->offsite === 'failed') {
            $this->tellAdmins($run);
        }

        return $run;
    }

    /**
     * Keeps the newest backup of each of the last N days, weeks and months (and always the newest);
     * removes the rest from this server and from the off-server copy.
     */
    public function prune(string $kind): int
    {
        $keep = config('backup.keep');
        $runs = BackupRun::query()->where('kind', $kind)->where('status', 'ok')->orderByDesc('started_at')->orderByDesc('id')->get();
        $kept = collect([$runs->first()?->id]);
        foreach (['daily' => 'Y-m-d', 'weekly' => 'o-W', 'monthly' => 'Y-m'] as $rule => $format) {
            $kept = $kept->merge($runs->groupBy(fn ($r) => $r->started_at->format($format))->take(max(0, (int) $keep[$rule]))->map(fn ($g) => $g->first()->id)->values());
        }

        $removed = 0;
        foreach ($runs->whereNotIn('id', $kept->filter()->unique()->all()) as $run) {
            $this->remove($run);
            $removed++;
        }

        return $removed;
    }

    public function remove(BackupRun $run): void
    {
        foreach (array_filter([$run->disk, $run->offsite === 'ok' ? config('backup.offsite_disk') : null]) as $disk) {
            try {
                Storage::disk($disk)->delete($run->filename);
            } catch (Throwable $e) {
                report($e);
            }
        }
        $run->forceFill(['status' => 'pruned', 'offsite' => $run->offsite === 'ok' ? 'pruned' : $run->offsite])->save();
    }

    /** The last good backup of each kind, for the health warning. */
    public static function lastGood(string $kind = 'database'): ?BackupRun
    {
        return BackupRun::query()->where('kind', $kind)->where('status', 'ok')->latest('started_at')->first();
    }

    public static function isStale(): bool
    {
        $last = self::lastGood();

        return ! $last || $last->started_at->lt(Carbon::now()->subHours((int) config('backup.warn_after_hours', 26)));
    }

    protected function put(string $disk, string $name, string $path): void
    {
        $stream = fopen($path, 'rb');
        try {
            Storage::disk($disk)->writeStream($name, $stream);
        } finally {
            is_resource($stream) && fclose($stream);
        }
        $size = Storage::disk($disk)->size($name);
        if ($size !== filesize($path)) {
            throw new RuntimeException("The copy on \"{$disk}\" is {$size} bytes, not ".filesize($path).'.');
        }
    }

    /** @return array{files: int} */
    protected function writeFiles(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is needed to back up uploaded files.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the files backup.');
        }
        $count = 0;
        foreach (['app/public', 'app/private'] as $dir) {
            $root = storage_path($dir);
            if (! is_dir($root)) {
                continue;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && $file->getFilename() !== '.gitignore') {
                    $zip->addFile($file->getPathname(), $dir.'/'.ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/'));
                    $count++;
                }
            }
        }
        if ($count === 0) {
            $zip->addFromString('README.txt', 'No uploaded files yet.');
        }
        if (! $zip->close()) {
            throw new RuntimeException('Could not finish the files backup.');
        }

        return ['files' => $count];
    }

    protected function verifyZip(string $path): bool
    {
        $zip = new ZipArchive;
        $ok = $zip->open($path, ZipArchive::CHECKCONS) === true && $zip->numFiles > 0;
        $ok && $zip->close();

        return $ok;
    }

    protected function tellAdmins(BackupRun $run): void
    {
        $to = config('backup.notify') ?: PlatformUser::query()->where('role', 'super_admin')->pluck('email')->all();
        if (! $to) {
            return;
        }
        $what = $run->status === 'failed' ? "The {$run->kind} backup failed" : "The off-server copy of the {$run->kind} backup failed";
        try {
            Mail::raw("{$what} at {$run->started_at?->format('j M Y, H:i')}.\n\n{$run->error}\n\nOpen Super Admin → System → Backups to try again.", function ($m) use ($to, $what) {
                $m->to($to)->subject('Skooline: '.$what);
            });
        } catch (Throwable $e) {
            Log::error('Could not email the backup failure', ['error' => $e->getMessage()]);
        }
    }
}
