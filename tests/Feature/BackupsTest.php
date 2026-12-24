<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BackupRun;
use App\Models\PaperImage;
use App\Models\PaperQuestion;
use App\Models\QuestionPaper;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Services\Backups\BackupRunner;
use App\Services\Maintenance\Cleanup;
use App\Support\BackupCipher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class BackupsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('backups');
        Storage::fake('offsite');
        config(['backup.disk' => 'backups', 'backup.offsite_disk' => 'offsite', 'backup.password' => 'correct horse battery']);
    }

    protected function tmp(string $name): string
    {
        return sys_get_temp_dir().'/'.uniqid('bk-').'-'.$name;
    }

    /** @return list<string> */
    protected function sentMail(): array
    {
        return collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage()->getSubject())->all();
    }

    public function test_nightly_backup_is_encrypted_checked_copied_off_server_and_restores(): void
    {
        $school = $this->createSchool();
        $this->superAdmin(['email' => 'owner@aivrasol.test']);

        $run = app(BackupRunner::class)->run('database');

        $this->assertSame('ok', $run->status, (string) $run->error);
        $this->assertSame('ok', $run->offsite);
        $this->assertTrue($run->encrypted);
        $this->assertStringEndsWith('.sql.gz.enc', $run->filename);
        Storage::disk('backups')->assertExists($run->filename);
        Storage::disk('offsite')->assertExists($run->filename);
        $this->assertSame($run->sha256, hash('sha256', Storage::disk('offsite')->get($run->filename)));
        $this->assertSame(1, $run->details['rows']['schools']);
        $this->assertSame([], $this->sentMail());

        // Decrypt, then load it into an empty database: the same rows come back
        $enc = Storage::disk('backups')->path($run->filename);
        $this->assertTrue(BackupCipher::isEncrypted($enc));
        $this->assertStringNotContainsString('Greenfield', file_get_contents($enc));
        $gz = $this->tmp('restore.sql.gz');
        BackupCipher::decrypt($enc, $gz, 'correct horse battery');
        $sql = gzdecode(file_get_contents($gz));
        $this->assertStringContainsString('-- End of Skooline backup', $sql);

        if (DB::connection()->getDriverName() === 'sqlite') {
            $fresh = new \PDO('sqlite::memory:');
            $fresh->exec($sql);
            foreach (['schools', 'users', 'plans', 'platform_users'] as $table) {
                $this->assertSame(DB::table($table)->count(), (int) $fresh->query("SELECT count(*) FROM \"{$table}\"")->fetchColumn(), $table);
            }
            $this->assertSame($school->name, $fresh->query('SELECT name FROM schools')->fetchColumn());
        }
    }

    public function test_wrong_password_and_changed_or_cut_files_are_refused(): void
    {
        $plain = $this->tmp('plain.bin');
        file_put_contents($plain, random_bytes(200_000)); // more than three pieces
        $enc = $this->tmp('x.enc');
        BackupCipher::encrypt($plain, $enc, 'right');

        $out = $this->tmp('out.bin');
        BackupCipher::decrypt($enc, $out, 'right');
        $this->assertSame(hash_file('sha256', $plain), hash_file('sha256', $out));

        $fails = function (string $file, string $password, string $message) use ($out) {
            try {
                BackupCipher::decrypt($file, $out, $password);
                $this->fail('Decrypted although it should not');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        };
        $fails($enc, 'wrong', 'Wrong password');

        $changed = $this->tmp('changed.enc');
        $bytes = file_get_contents($enc);
        $bytes[100_000] = chr(ord($bytes[100_000]) ^ 1);
        file_put_contents($changed, $bytes);
        $fails($changed, 'right', 'damaged');

        // Cut inside a piece, or cleanly after a whole piece: both refused
        $cut = $this->tmp('cut.enc');
        file_put_contents($cut, substr(file_get_contents($enc), 0, 65536 * 2 + 200));
        $fails($cut, 'right', 'damaged');
        $header = strlen(BackupCipher::MAGIC) + 16 + 8 + 24;
        file_put_contents($cut, substr(file_get_contents($enc), 0, $header + 2 * (65536 + 17)));
        $fails($cut, 'right', 'incomplete');

        // An empty file still round-trips
        file_put_contents($plain, '');
        BackupCipher::encrypt($plain, $enc, 'right');
        BackupCipher::decrypt($enc, $out, 'right');
        $this->assertSame('', file_get_contents($out));
    }

    public function test_old_backups_are_removed_by_the_keep_rules(): void
    {
        config(['backup.keep' => ['daily' => 3, 'weekly' => 2, 'monthly' => 2]]);
        Carbon::setTestNow('2026-12-24 02:15:00'); // a Thursday
        foreach (range(0, 69) as $daysAgo) {
            $at = now()->subDays($daysAgo);
            $name = 'aivrasol-db-'.$at->format('Y-m-d').'.sql.gz.enc';
            Storage::disk('backups')->put($name, 'x');
            Storage::disk('offsite')->put($name, 'x');
            BackupRun::create(['kind' => 'database', 'trigger' => 'schedule', 'status' => 'ok', 'offsite' => 'ok', 'filename' => $name, 'disk' => 'backups', 'started_at' => $at]);
        }

        app(BackupRunner::class)->prune('database');

        $kept = BackupRun::query()->where('status', 'ok')->orderByDesc('started_at')->get()->map(fn ($r) => $r->started_at->toDateString())->all();
        // 3 days, newest of this and last week (20 Dec), newest of this and last month (30 Nov)
        $this->assertSame(['2026-12-24', '2026-12-23', '2026-12-22', '2026-12-20', '2026-11-30'], $kept);
        $this->assertCount(5, Storage::disk('backups')->files());
        $this->assertCount(5, Storage::disk('offsite')->files());
        $this->assertSame(65, BackupRun::query()->where('status', 'pruned')->where('offsite', 'pruned')->count());
        Carbon::setTestNow();
    }

    public function test_a_failed_backup_is_recorded_and_the_super_admins_are_emailed(): void
    {
        $this->superAdmin(['email' => 'owner@aivrasol.test']);
        $this->superAdmin(['email' => 'support@aivrasol.test', 'role' => 'support']);
        config(['backup.disk' => 'missing-disk']);

        $run = app(BackupRunner::class)->run('database');
        $this->assertSame('failed', $run->status);
        $this->assertNotEmpty($run->error);
        $this->assertSame(['Skooline: The database backup failed'], $this->sentMail());
        $to = collect(app('mailer')->getSymfonyTransport()->messages())->first()->getOriginalMessage()->getTo();
        $this->assertSame(['owner@aivrasol.test'], array_map(fn ($a) => $a->getAddress(), $to));
        $this->assertTrue(BackupRunner::isStale());
        $this->assertSame([], glob(storage_path('app/backup-tmp/*')) ?: []); // nothing half-written left
    }

    public function test_off_server_failure_keeps_the_local_backup_and_warns(): void
    {
        $this->superAdmin();
        config(['filesystems.disks.broken' => ['driver' => 'local', 'root' => '/proc/no-such-place', 'throw' => true], 'backup.offsite_disk' => 'broken']);

        $run = app(BackupRunner::class)->run('database');
        $this->assertSame('ok', $run->status);
        $this->assertSame('failed', $run->offsite);
        $this->assertStringContainsString('off-server copy failed', $run->error);
        Storage::disk('backups')->assertExists($run->filename);
        $this->assertSame(['Skooline: The off-server copy of the database backup failed'], $this->sentMail());
        $this->assertFalse(BackupRunner::isStale());
    }

    public function test_files_backup_and_one_at_a_time(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('schools/1/photos/a.jpg', 'photo');
        $run = app(BackupRunner::class)->run('files');
        $this->assertSame('ok', $run->status, (string) $run->error);
        $this->assertStringEndsWith('.zip.enc', $run->filename);

        $lock = cache()->lock('backup-running', 60);
        $lock->get();
        try {
            app(BackupRunner::class)->run('database');
            $this->fail('A second backup ran at the same time');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Another backup is running', $e->getMessage());
        } finally {
            $lock->release();
        }
    }

    public function test_cleanup_removes_only_what_piles_up(): void
    {
        Storage::fake('local');
        $school = $this->createSchool();
        DB::table('activity_logs')->insert([
            ['action' => 'old', 'description' => 'old', 'actor_type' => 'system', 'created_at' => now()->subDays(800)],
            ['action' => 'new', 'description' => 'new', 'actor_type' => 'system', 'created_at' => now()->subDays(10)],
        ]);
        DB::table('cache')->insert([['key' => 'gone', 'value' => 'x', 'expiration' => now()->subMinute()->timestamp], ['key' => 'kept', 'value' => 'x', 'expiration' => now()->addHour()->timestamp]]);
        DB::table('password_reset_tokens')->insert(['email' => 'a@b.test', 'token' => 'x', 'created_at' => now()->subDays(3)]);

        // Pictures: one in a question body, one only in an MCQ option (stored as JSON), one unused
        [$inBody, $inOption, $unused] = $school->run(function () {
            $paper = QuestionPaper::create(['class_id' => SchoolClass::create(['name' => 'Class 1'])->id, 'subject_id' => Subject::create(['name' => 'Art'])->id, 'title' => 'T']);
            $section = $paper->sections()->create(['title' => 'A', 'kind' => 'objective']);
            $images = collect([1, 2, 3])->map(fn ($i) => tap(PaperImage::create(['question_paper_id' => $paper->id, 'path' => "schools/x/papers/{$i}.png"]), fn ($img) => Storage::put($img->path, 'png')));
            $images->each(fn ($img) => $img->forceFill(['created_at' => now()->subDays(5)])->save());
            PaperQuestion::create(['question_paper_id' => $paper->id, 'paper_section_id' => $section->id, 'type' => 'mcq',
                'body' => '<p><img src="/greenfield/exams/paper-images/'.$images[0]->id.'"></p>',
                'options' => [['html' => '<img src="/greenfield/exams/paper-images/'.$images[1]->id.'">', 'correct' => true], ['html' => 'b']]]);

            return $images->all();
        });

        $dry = app(Cleanup::class)->run(dryRun: true);
        $this->assertSame(1, $dry['activity log rows']);
        $this->assertSame(1, $dry['unused paper pictures']);
        $this->assertSame(2, ActivityLog::query()->count());

        $done = app(Cleanup::class)->run();
        $this->assertSame(1, $done['activity log rows']);
        $this->assertSame(['new'], ActivityLog::query()->pluck('action')->all());
        $this->assertSame(['kept'], DB::table('cache')->pluck('key')->all());
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertSame([$inBody->id, $inOption->id], PaperImage::withoutGlobalScopes()->orderBy('id')->pluck('id')->all());
        Storage::assertExists($inOption->path);
        Storage::assertMissing($unused->path);
    }

    public function test_super_admin_sees_backups_runs_one_and_downloads_it(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'web');

        $this->get(route('admin.system'))->assertOk()->assertSee('Automatic backups')->assertSee('No good database backup');
        $this->post(route('admin.system.backups.run'), ['kind' => 'database'])->assertSessionHas('success');
        $run = BackupRun::query()->sole();
        $this->assertSame($admin->id, $run->started_by);
        $this->get(route('admin.system'))->assertSee($run->filename === null ? '' : substr($run->sha256, 0, 12))->assertDontSee('No good database backup');
        $this->get(route('admin.system.backups.download', $run))->assertOk()->assertDownload($run->filename);
        $this->post(route('admin.system.cleanup'))->assertSessionHas('success');

        $this->actingAs($this->superAdmin(['role' => 'support']), 'web');
        $this->get(route('admin.system.backups.download', $run))->assertForbidden();
        $this->post(route('admin.system.backups.run'), ['kind' => 'database'])->assertForbidden();
    }

    public function test_system_page_opens_before_the_update_that_adds_backups_has_run(): void
    {
        // Production right after uploading this version: code is new, the migration hasn't run yet.
        Schema::drop('backup_runs');
        DB::table('migrations')->where('migration', '2026_12_08_000001_create_backup_runs')->delete();
        Cache::flush();
        $this->actingAs($this->superAdmin(), 'web');

        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.system'));
        $this->get(route('admin.system'))->assertOk()->assertSee('Run updates')->assertSee('Automatic backups start once the database updates');
        $this->post(route('admin.system.backups.run'), ['kind' => 'database'])->assertRedirect();
        $this->assertSame(['activity log rows' => 0], array_slice(app(Cleanup::class)->run(), 0, 1));

        // Pressing "Run updates" creates the table and the backups section works
        $this->post(route('admin.system.migrate'))->assertRedirect();
        $this->get(route('admin.system'))->assertOk()->assertDontSee('Automatic backups start once');
        $this->assertSame('ok', app(BackupRunner::class)->run('database')->status);
    }
}
