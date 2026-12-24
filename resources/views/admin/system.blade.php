<x-layouts.admin heading="System" subheading="Server status, backups and database updates.">
    @php $ago = fn ($run) => $run ? $run->started_at->diffForHumans() : 'never'; @endphp
    @if ($stale)
        <div class="alert alert-danger mb-6"><x-icon name="alert" class="mt-px" /><div>
            <p class="font-semibold">No good database backup in the last {{ config('backup.warn_after_hours') }} hours</p>
            <p class="mt-0.5">Last good backup: {{ $ago($lastDb) }}. Check that the cron job below runs every minute, then press "Back up now".</p>
        </div></div>
    @endif

    @unless ($backupsReady)
        <div class="alert alert-warning mb-6"><x-icon name="alert" class="mt-px" /><p>Automatic backups start once the database updates below have run. Press <strong>Run updates</strong> first.</p></div>
    @endunless

    <section class="card mb-6" @unless ($backupsReady) hidden @endunless>
        <div class="card-header flex-wrap gap-3">
            <div>
                <h2 class="card-title">Automatic backups</h2>
                <p class="mt-0.5 text-sm text-muted">Database every night at {{ $backupSetup['time'] }}, uploaded files every week. Each backup is read back to check it before it is kept.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('admin.system.backups.run') }}" data-confirm="Back up the database now? It can take a minute on a large database.">@csrf<input type="hidden" name="kind" value="database"><button class="btn btn-primary"><x-icon name="database" size="4" /> Back up now</button></form>
                <form method="POST" action="{{ route('admin.system.backups.run') }}">@csrf<input type="hidden" name="kind" value="files"><button class="btn btn-secondary">Back up files</button></form>
            </div>
        </div>
        <div class="grid gap-px border-b border-line bg-line sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                ['Last database backup', $ago($lastDb), $lastDb ? $lastDb->sizeLabel() : 'none kept yet', $lastDb && ! $stale],
                ['Last files backup', $ago($lastFiles), $lastFiles ? ($lastFiles->details['files'] ?? 0).' files, '.$lastFiles->sizeLabel() : 'none kept yet', (bool) $lastFiles],
                ['Encryption', $backupSetup['encrypted'] ? 'On' : 'Off', $backupSetup['encrypted'] ? 'Backups need BACKUP_PASSWORD to restore' : 'Set BACKUP_PASSWORD in .env', $backupSetup['encrypted']],
                ['Off-server copy', $backupSetup['offsite'] ? 'On' : 'Off', $backupSetup['offsite'] ? 'Copied to '.config('backup.offsite_disk') : 'Set up S3 / R2 / B2 (docs/BACKUPS.md)', $backupSetup['offsite']],
            ] as [$label, $value, $hint, $good])
                <div class="bg-white px-5 py-4">
                    <p class="text-xs font-medium text-muted">{{ $label }}</p>
                    <p class="mt-1 flex items-center gap-2 text-base font-semibold text-ink"><span class="size-2 rounded-full {{ $good ? 'bg-success' : 'bg-warning' }}" aria-hidden="true"></span>{{ $value }}</p>
                    <p class="mt-0.5 text-xs text-muted">{{ $hint }}</p>
                </div>
            @endforeach
        </div>
        @if ($backups->isEmpty())
            <p class="px-5 py-8 text-center text-sm text-muted">No backups yet. Press "Back up now", or wait for tonight's.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>When</th><th>What</th><th>Result</th><th class="text-right">Size</th><th>Checksum (SHA-256)</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($backups as $b)
                            <tr>
                                <td class="whitespace-nowrap">{{ $b->started_at?->format('j M Y, H:i') }}<span class="block text-xs text-muted">{{ $b->trigger === 'manual' ? 'by '.($b->starter?->name ?? 'command') : 'nightly' }}</span></td>
                                <td>{{ ucfirst($b->kind) }}@if ($b->encrypted) <span class="badge badge-neutral">encrypted</span>@endif @if ($b->offsite === 'ok')<span class="badge badge-info">off-server</span>@endif</td>
                                <td>
                                    <span class="badge {{ ['ok' => 'badge-success', 'failed' => 'badge-danger', 'running' => 'badge-warning', 'pruned' => 'badge-neutral'][$b->status] ?? 'badge-neutral' }}">{{ ['ok' => 'Kept', 'failed' => 'Failed', 'running' => 'Running', 'pruned' => 'Removed (old)'][$b->status] ?? $b->status }}</span>
                                    @if ($b->error)<span class="mt-1 block max-w-sm text-xs text-danger">{{ \Illuminate\Support\Str::limit($b->error, 160) }}</span>@endif
                                </td>
                                <td class="text-right tabular">{{ $b->size ? $b->sizeLabel() : '—' }}</td>
                                <td class="font-mono text-xs text-muted" title="{{ $b->sha256 }}">{{ $b->sha256 ? substr($b->sha256, 0, 12).'…' : '—' }}</td>
                                <td class="text-right">@if ($b->status === 'ok')<a href="{{ route('admin.system.backups.download', $b) }}" class="btn btn-ghost btn-sm" data-no-progress><x-icon name="download" size="4" /> Download</a>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <p class="border-t border-line px-5 py-3 text-xs text-muted">Kept: the newest of each of the last {{ $backupSetup['keep']['daily'] }} days, {{ $backupSetup['keep']['weekly'] }} weeks and {{ $backupSetup['keep']['monthly'] }} months. To restore an encrypted backup: <span class="font-mono">php artisan skooline:backup-decrypt file.sql.gz.enc</span>, then import the .sql.gz into an empty database.</p>
    </section>

    <section class="card mb-6">
        <div class="card-header flex-wrap gap-3">
            <div>
                <h2 class="card-title">Clean-up</h2>
                <p class="mt-0.5 text-sm text-muted">Every night: activity log older than {{ config('backup.cleanup.activity_log_days') }} days, expired links, sessions and cache, old failed jobs, and pictures no paper uses. School records are never touched.</p>
            </div>
            <form method="POST" action="{{ route('admin.system.cleanup') }}" data-confirm="Run the clean-up now?">@csrf<button class="btn btn-secondary">Clean up now</button></form>
        </div>
        <p class="px-5 py-3 text-sm text-body">
            @if ($lastCleanup)
                Last run {{ \Illuminate\Support\Carbon::parse($lastCleanup['at'])->diffForHumans() }}: {{ collect($lastCleanup['removed'] ?? [])->filter()->map(fn ($n, $what) => number_format($n).' '.$what)->join(', ') ?: 'nothing to remove' }}.
            @else
                Not run yet.
            @endif
        </p>
    </section>

    <div class="grid gap-6 xl:grid-cols-2">
        <section class="card">
            <div class="card-header"><h2 class="card-title">Server</h2></div>
            <dl class="card-body space-y-3 text-sm">
                @foreach ($checks as $label => $value)
                    <div class="grid grid-cols-[10rem_1fr] gap-3">
                        <dt class="text-muted">{{ $label }}</dt>
                        <dd class="break-words text-ink">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section class="card">
            <div class="card-header">
                <h2 class="card-title">Database updates</h2>
                @if (count($pending))
                    <span class="badge badge-warning">{{ count($pending) }} pending</span>
                @else
                    <span class="badge badge-success">Up to date</span>
                @endif
            </div>
            <div class="card-body space-y-4 text-sm">
                <p class="text-body">After uploading a new version of AivraSol, run the updates here. Existing data is kept.</p>
                @if (count($pending))
                    <ul class="space-y-1 rounded border border-line bg-canvas p-3 font-mono text-xs text-ink">
                        @foreach ($pending as $migration)<li class="break-all">{{ $migration }}</li>@endforeach
                    </ul>
                    <form method="POST" action="{{ route('admin.system.migrate') }}" data-confirm="Run database updates now? Take a database backup first.">
                        @csrf
                        <button class="btn btn-primary"><x-icon name="refresh" size="4" /> Run updates</button>
                    </form>
                @endif
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Download a copy</h2>
                    <p class="mt-0.5 text-sm text-muted">A fresh, unencrypted copy straight to your computer, e.g. before an update. It holds every school's data: keep it safe.</p>
                </div>
            </div>
            <div class="card-body flex flex-wrap gap-3">
                <form method="POST" action="{{ route('admin.system.backup') }}" data-no-progress>
                    @csrf
                    <button class="btn btn-primary"><x-icon name="download" size="4" /> Database (.sql.gz)</button>
                </form>
                @if ($canZip)
                    <form method="POST" action="{{ route('admin.system.files') }}" data-no-progress>
                        @csrf
                        <button class="btn btn-secondary"><x-icon name="download" size="4" /> Uploaded files (.zip)</button>
                    </form>
                @endif
            </div>
            <p class="border-t border-line px-5 py-3 text-xs text-muted">To restore: create an empty database, then phpMyAdmin → Import the .sql.gz file.</p>
        </section>

        <form method="POST" action="{{ route('admin.system.maintenance') }}" class="card">
            @csrf
            <div class="card-header">
                <div>
                    <h2 class="card-title">Maintenance mode</h2>
                    <p class="mt-0.5 text-sm text-muted">Shows a "back soon" page on the website and all school portals. This panel keeps working.</p>
                </div>
                <span class="badge {{ ! empty($maintenance['on']) ? 'badge-warning' : 'badge-success' }}">{{ ! empty($maintenance['on']) ? 'On' : 'Off' }}</span>
            </div>
            <div class="card-body space-y-4">
                <label class="flex items-start gap-3">
                    <input type="hidden" name="on" value="0">
                    <input type="checkbox" name="on" value="1" class="checkbox mt-0.5" @checked(! empty($maintenance['on']))>
                    <span class="text-sm font-semibold text-ink">Turn on maintenance mode</span>
                </label>
                <x-form.textarea name="message" label="Message for visitors (optional)" rows="2" :value="$maintenance['message'] ?? ''" maxlength="500" />
            </div>
            <div class="flex justify-end border-t border-line px-5 py-4"><button class="btn btn-primary">Save</button></div>
        </form>

        <section class="card xl:col-span-2">
            <div class="card-header"><h2 class="card-title">Cron job (required)</h2></div>
            <div class="card-body space-y-3 text-sm">
                <p class="text-body">Add this once in cPanel → Cron Jobs or hPanel → Advanced → Cron Jobs, set to run <strong>every minute</strong>. It expires overdue subscriptions, sends reminder emails and queued messages.</p>
                <div class="flex items-center gap-2 rounded border border-line bg-canvas p-3">
                    <code class="min-w-0 flex-1 break-all text-xs text-ink">{{ $cron }}</code>
                    <button type="button" class="btn btn-secondary btn-sm shrink-0" data-copy="{{ $cron }}"><x-icon name="copy" size="4" /> Copy</button>
                </div>
            </div>
        </section>
    </div>
</x-layouts.admin>
