<?php

namespace App\Services\Maintenance;

use App\Models\BackupRun;
use App\Models\PaperImage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Removes what only piles up: old activity log rows, expired password links and sessions,
 * expired cache rows, old failed and finished jobs, records of removed backups, half-written
 * backup files, and question paper pictures no paper or bank question uses any more.
 *
 * Nothing a school works with (students, fees, marks, attendance…) is touched.
 * Deletes go in small batches so the tables stay usable while it runs.
 */
class Cleanup
{
    protected const BATCH = 2000;

    /** @return array<string, int> what was (or, with $dryRun, would be) removed */
    public function run(bool $dryRun = false): array
    {
        $now = Carbon::now();
        $c = config('backup.cleanup');
        $done = [];

        $done['activity log rows'] = $this->purge('activity_logs', fn ($q) => $q->where('created_at', '<', $now->copy()->subDays($c['activity_log_days'])), $dryRun);
        $done['expired password links'] = $this->purge('password_reset_tokens', fn ($q) => $q->where('created_at', '<', $now->copy()->subDay()), $dryRun, 'email')
            + $this->purge('school_password_resets', fn ($q) => $q->where('created_at', '<', $now->copy()->subDay()), $dryRun);
        $done['expired sessions'] = $this->purge('sessions', fn ($q) => $q->where('last_activity', '<', $now->copy()->subMinutes((int) config('session.lifetime') + 60)->timestamp), $dryRun, 'id');
        $done['expired cache rows'] = $this->purge('cache', fn ($q) => $q->where('expiration', '<', $now->timestamp), $dryRun, 'key')
            + $this->purge('cache_locks', fn ($q) => $q->where('expiration', '<', $now->timestamp), $dryRun, 'key');
        $done['old failed jobs'] = $this->purge('failed_jobs', fn ($q) => $q->where('failed_at', '<', $now->copy()->subDays($c['failed_jobs_days'])), $dryRun);
        $done['finished job batches'] = $this->purge('job_batches', fn ($q) => $q->whereNotNull('finished_at')->where('finished_at', '<', $now->copy()->subDays($c['finished_batches_days'])->timestamp), $dryRun, 'id');
        $done['old backup records'] = $this->purge('backup_runs', fn ($q) => $q->whereIn('status', ['pruned', 'failed'])->where('started_at', '<', $now->copy()->subDays(180)), $dryRun);
        $done['unused paper pictures'] = $this->unusedImages($now->copy()->subDays($c['unused_images_days']), $dryRun);
        $done['half-written backup files'] = $this->staleTempFiles($dryRun);

        return $done;
    }

    protected function purge(string $table, callable $where, bool $dryRun, string $key = 'id'): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }
        $query = fn () => tap(DB::table($table), $where);
        if ($dryRun) {
            return $query()->count();
        }

        $total = 0;
        do {
            $keys = $query()->limit(self::BATCH)->pluck($key)->all();
            $deleted = $keys ? DB::table($table)->whereIn($key, $keys)->delete() : 0;
            $total += $deleted;
        } while ($deleted === self::BATCH);

        return $total;
    }

    /** Pictures that no question, answer, option or paper instructions show any more. */
    protected function unusedImages(Carbon $olderThan, bool $dryRun): int
    {
        $removed = 0;
        $candidates = PaperImage::withoutGlobalScopes()->where('created_at', '<', $olderThan)->get()->groupBy('school_id');
        foreach ($candidates as $schoolId => $images) {
            $used = $this->usedImageIds((int) $schoolId);
            foreach ($images as $image) {
                if (isset($used[$image->id])) {
                    continue;
                }
                if (! $dryRun) {
                    Storage::delete($image->path);
                    $image->delete();
                }
                $removed++;
            }
        }

        return $removed;
    }

    /** @return array<int, true> ids of pictures a school's papers and bank still show */
    protected function usedImageIds(int $schoolId): array
    {
        $used = [];
        $scan = function (string $table, array $columns) use ($schoolId, &$used) {
            DB::table($table)->where('school_id', $schoolId)->select(['id', ...$columns])->orderBy('id')->chunk(500, function ($rows) use ($columns, &$used) {
                foreach ($rows as $row) {
                    foreach ($columns as $column) {
                        // Plain HTML has ".../paper-images/12"; JSON (MCQ options) has "...\/paper-images\/12".
                        preg_match_all('#paper-images\\\\?/(\d+)#', (string) $row->{$column}, $m);
                        foreach ($m[1] as $id) {
                            $used[(int) $id] = true;
                        }
                    }
                }
            });
        };
        $scan('paper_questions', ['body', 'answer', 'options']);
        $scan('question_bank', ['body', 'answer', 'options']);
        $scan('question_papers', ['instructions']);

        return $used;
    }

    protected function staleTempFiles(bool $dryRun): int
    {
        $dir = storage_path('app/backup-tmp');
        $removed = 0;
        foreach (is_dir($dir) ? (glob($dir.'/*') ?: []) : [] as $file) {
            if (is_file($file) && filemtime($file) < time() - 86400) {
                $dryRun || @unlink($file);
                $removed++;
            }
        }
        if (! Schema::hasTable('backup_runs')) {
            return $removed;
        }
        // Backups still being written have a "running" record: older ones were interrupted.
        $stuck = BackupRun::query()->where('status', 'running')->where('started_at', '<', now()->subHours(6));
        if (! $dryRun) {
            $stuck->update(['status' => 'failed', 'error' => 'Stopped before it finished (the server or PHP stopped it).', 'finished_at' => now()]);
        }

        return $removed;
    }
}
