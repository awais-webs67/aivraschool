@php
    $layout = $paper->layout();
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $builderMeta = [
        'types' => \App\Models\PaperQuestion::TYPES,
        'kinds' => collect(\App\Models\PaperSection::KINDS)->map(fn ($k) => $k[0]),
        'difficulties' => \App\Models\PaperQuestion::DIFFICULTIES,
        'chapters' => $chapters,
    ];
@endphp
<x-layouts.school :heading="$paper->title" :assets="['resources/css/paper.css', 'resources/js/paper-builder.js']" :subheading="collect([$paper->schoolClass?->name, $paper->subject?->name, $paper->exam?->name])->filter()->join(', ')">
    <x-slot:actions>
        <span class="badge {{ $paper->statusBadge() }}">{{ \App\Models\QuestionPaper::STATUSES[$paper->status] }}</span>
        <a href="{{ route('school.papers.print', $paper) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" size="4" /> Paper</a>
        <a href="{{ route('school.papers.key', $paper) }}" target="_blank" class="btn btn-secondary"><x-icon name="check-circle" size="4" /> Answer key</a>
        @if ($canEdit && in_array($paper->status, ['draft', 'returned'], true) && ($isAuthor || ! $canApprove))
            <form method="POST" action="{{ route('school.papers.submit', $paper) }}">@csrf<button class="btn btn-primary"><x-icon name="send" size="4" /> Send for approval</button></form>
        @endif
        @if ($canApprove && $paper->status !== 'approved')
            <form method="POST" action="{{ route('school.papers.approve', $paper) }}" data-confirm="Approve this paper? It will be locked for printing.">@csrf<button class="btn btn-primary"><x-icon name="check" size="4" /> Approve</button></form>
        @endif
    </x-slot:actions>

    <div class="mb-4 space-y-3">
        @if ($paper->status === 'returned' && $paper->review_note)
            <div class="alert alert-danger"><x-icon name="alert" class="mt-px" /><div><p class="font-semibold">Sent back for changes</p><p class="mt-0.5 whitespace-pre-line">{{ $paper->review_note }}</p></div></div>
        @endif
        @if ($paper->status === 'submitted')
            <div class="alert alert-warning"><x-icon name="clock" class="mt-px" /><p>Waiting for approval since {{ $paper->submitted_at?->format('j M Y, g:i a') }}.@if (! $canApprove) You can read it; it can't be changed until it is approved or sent back.@endif</p></div>
        @endif
        @if ($paper->status === 'approved')
            <div class="alert alert-success"><x-icon name="lock" class="mt-px" /><p>Approved by {{ $paper->approver?->name ?? 'the principal' }} on {{ $paper->approved_at?->format('j M Y') }}. The paper is locked. @if ($canApprove)Reopen it below to make changes.@endif</p></div>
        @endif
    </div>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">Paper details</h2>
                    <span id="save-status" class="text-xs text-muted" aria-live="polite">@if ($canEdit)All changes saved @else Read only @endif</span>
                </div>
                <div class="card-body grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-paper-details>
                    <x-form.input name="title" label="Title" :value="$paper->title" required maxlength="150" class="sm:col-span-2" data-paper-field :disabled="! $canEdit" />
                    <x-form.select name="exam_id" label="Exam" placeholder="Not for an exam" :value="$paper->exam_id" :options="$exams->pluck('name', 'id')->all()" data-paper-field :disabled="! $canEdit" />
                    <x-form.input name="paper_date" type="date" label="Date of the paper" :value="$paper->paper_date?->toDateString()" data-paper-field :disabled="! $canEdit" />
                    <x-form.input name="duration_minutes" type="number" min="5" max="600" step="5" label="Time allowed (minutes)" :value="$paper->duration_minutes" data-paper-field :disabled="! $canEdit" />
                    <x-form.select name="language" label="Paper language" required :value="$paper->language" :options="\App\Models\QuestionPaper::LANGUAGES" data-paper-field :disabled="! $canEdit" />
                    <div class="sm:col-span-2 lg:col-span-3">
                        <p class="label">Instructions for students</p>
                        <div data-rich="instructions" data-placeholder="e.g. Attempt all questions. Use a blue or black pen." class="rich-field">{!! $paper->instructions !!}</div>
                    </div>
                </div>
            </section>

            <div id="paper-builder" data-paper-builder
                data-base="{{ route('school.papers.edit', $paper) }}"
                data-image-url="{{ route('school.papers.images.store', $paper) }}"
                data-bank-url="{{ route('school.papers.bank.search', $paper) }}"
                data-can-edit="{{ $canEdit ? '1' : '0' }}"
                data-rtl="{{ $paper->isUrdu() ? '1' : '0' }}"
                data-mcq-columns="{{ $layout['mcq_columns'] }}"
                @if ($paper->isUrdu()) lang="ur" @endif>
                <p class="card px-5 py-10 text-center text-sm text-muted">Loading the paper…</p>
            </div>
            <script type="application/json" id="paper-state">{!! json_encode($state, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
            <script type="application/json" id="paper-meta">{!! json_encode($builderMeta, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
        </div>

        <aside class="space-y-6 xl:sticky xl:top-20 xl:self-start">
            <section class="card">
                <div class="card-header"><h2 class="card-title">Marks</h2><span class="text-2xl font-semibold text-ink tabular" id="paper-total">{{ $fmt($paper->total_marks) }}</span></div>
                <ul id="paper-sections-summary" class="divide-y divide-line text-sm"></ul>
            </section>

            @if ($examPaper)
                <section class="card">
                    <div class="card-header"><h2 class="card-title">Exam marks</h2><span class="badge badge-info">Linked</span></div>
                    <div class="card-body space-y-3 text-sm">
                        <p class="text-body">{{ $examPaper->exam?->name }}: out of {{ $fmt($examPaper->max_marks) }}, pass {{ $fmt($examPaper->pass_marks) }}. {{ $examPaper->marks_count }} {{ \Illuminate\Support\Str::plural('student', $examPaper->marks_count) }} marked.</p>
                        <a href="{{ route('school.exams.show', $examPaper->exam_id) }}" class="btn btn-secondary w-full">Enter marks</a>
                        <a href="{{ route('school.exams.question-analysis', [$examPaper->exam_id, $examPaper]) }}" class="btn btn-ghost w-full"><x-icon name="chart" size="4" /> Question analysis</a>
                    </div>
                </section>
            @elseif ($paper->exam_id && $paper->status !== 'approved')
                <p class="rounded-md border border-line bg-white px-4 py-3 text-xs text-muted">When this paper is approved, {{ $paper->exam?->name }} gets its {{ $paper->subject?->name }} paper for {{ $paper->schoolClass?->name }} out of this paper's marks, and marks can be entered question by question.</p>
            @endif

            <section class="card" id="paper-problems-card">
                <div class="card-header"><h2 class="card-title">Before sending</h2><span id="paper-problems-count" class="badge badge-neutral"></span></div>
                <ul id="paper-problems" class="space-y-1.5 px-5 py-4 text-sm"></ul>
            </section>

            <details class="card group">
                <summary class="card-header cursor-pointer list-none"><h2 class="card-title">Print layout</h2><x-icon name="chevron-down" size="4" class="transition group-open:rotate-180" /></summary>
                <div class="card-body space-y-4" data-layout-form>
                    <x-form.select name="settings[header]" label="Heading style" :value="$layout['header']" :options="['classic' => 'Classic (centred)', 'boxed' => 'Boxed details', 'compact' => 'Compact (one line)']" data-layout-field :disabled="! $canEdit" />
                    <x-form.select name="settings[mcq_columns]" label="Multiple-choice options" :value="$layout['mcq_columns']" :options="[1 => 'One under another', 2 => 'Two in a row', 4 => 'Four in a row']" data-layout-field :disabled="! $canEdit" />
                    <x-form.select name="settings[font_size]" label="Text size" :value="$layout['font_size']" :options="[12 => 'Small', 13 => 'Normal', 14 => 'Large', 15 => 'Extra large']" data-layout-field :disabled="! $canEdit" />
                    <x-form.select name="settings[sets]" label="Sets" :value="$layout['sets']" :options="[1 => 'One set', 2 => 'Sets A and B', 3 => 'Sets A, B and C']" hint="Other sets mix the multiple-choice questions and options." data-layout-field :disabled="! $canEdit" />
                    <fieldset>
                        <legend class="label">Lines on the paper</legend>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach (\App\Models\QuestionPaper::HEADER_FIELDS as $key => $label)
                                <label class="flex items-center gap-2 text-sm text-body"><input type="checkbox" class="checkbox" name="settings[fields][]" value="{{ $key }}" data-layout-field @checked(in_array($key, $layout['fields'], true)) @disabled(! $canEdit)> {{ $label }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    <label class="flex items-center gap-2 text-sm text-body"><input type="checkbox" class="checkbox" name="settings[show_logo]" value="1" data-layout-field @checked($layout['show_logo']) @disabled(! $canEdit)> School logo</label>
                    <label class="flex items-center gap-2 text-sm text-body"><input type="checkbox" class="checkbox" name="settings[show_marks]" value="1" data-layout-field @checked($layout['show_marks']) @disabled(! $canEdit)> Marks beside each question</label>
                    <label class="flex items-center gap-2 text-sm text-body"><input type="checkbox" class="checkbox" name="settings[objective_separate]" value="1" data-layout-field @checked($layout['objective_separate']) @disabled(! $canEdit)> Objective part on its own sheet</label>
                    <x-form.input name="settings[footer]" label="Line at the end" :value="$layout['footer']" maxlength="120" data-layout-field :disabled="! $canEdit" />
                </div>
            </details>

            <section class="card">
                <div class="card-header"><h2 class="card-title">More</h2></div>
                <div class="card-body space-y-3">
                    <form method="POST" action="{{ route('school.papers.copy', $paper) }}">@csrf<button class="btn btn-secondary w-full"><x-icon name="copy" size="4" /> Make a copy</button></form>
                    @if ($canApprove && in_array($paper->status, ['submitted', 'draft'], true) && ! $isAuthor)
                        <form method="POST" action="{{ route('school.papers.return', $paper) }}" class="space-y-2" data-no-live-check>
                            @csrf
                            <x-form.textarea name="review_note" label="Send back with a note" rows="3" placeholder="What should the teacher change?" />
                            <button class="btn btn-secondary w-full">Send back</button>
                        </form>
                    @endif
                    @if ($canApprove && $paper->status === 'approved')
                        <form method="POST" action="{{ route('school.papers.reopen', $paper) }}" data-confirm="Reopen this approved paper for changes? It must be approved again.">@csrf<button class="btn btn-secondary w-full">Reopen for changes</button></form>
                    @endif
                    @if ($canEdit && ($isAuthor || $canApprove))
                        <form method="POST" action="{{ route('school.papers.destroy', $paper) }}" data-confirm="Delete this paper and all its questions?">@csrf @method('DELETE')<button class="btn btn-danger-outline w-full"><x-icon name="trash" size="4" /> Delete paper</button></form>
                    @endif
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="card-title">History</h2></div>
                <ul class="divide-y divide-line text-sm">
                    @forelse ($history as $h)
                        <li class="px-5 py-2.5"><p class="text-ink">{{ $h->description }}</p><p class="text-xs text-muted">{{ $h->actor_name ?? '' }} {{ $h->created_at?->diffForHumans() }}</p></li>
                    @empty
                        <li class="px-5 py-3 text-muted">Nothing yet.</li>
                    @endforelse
                </ul>
                <p class="border-t border-line px-5 py-2.5 text-xs text-muted">Written by {{ $paper->author?->name ?? '—' }}. Version {{ $paper->revision }}.</p>
            </section>
        </aside>
    </div>

    {{-- Equation editor --}}
    <dialog id="math-dialog" class="w-full max-w-xl rounded-lg border border-line p-0 shadow-pop backdrop:bg-ink/40">
        <form method="dialog" class="space-y-4 p-5" data-no-live-check>
            <div class="flex items-center justify-between"><h2 class="text-base font-semibold text-ink">Equation</h2><button value="cancel" class="btn btn-ghost btn-sm" aria-label="Close"><x-icon name="x" size="4" /></button></div>
            <div class="flex flex-wrap gap-1" id="math-palette"></div>
            <label for="math-latex" class="label">Written as LaTeX</label>
            <textarea id="math-latex" rows="3" class="input font-mono text-sm" spellcheck="false" placeholder="e.g. \frac{a}{b} or x^{2} + y^{2} = r^{2}"></textarea>
            <div class="min-h-14 rounded-md border border-line bg-canvas px-4 py-3 text-lg" id="math-preview" aria-live="polite"></div>
            <div class="flex justify-end gap-2"><button value="cancel" class="btn btn-ghost">Cancel</button><button value="ok" class="btn btn-primary" id="math-ok">Insert</button></div>
        </form>
    </dialog>

    {{-- Question bank --}}
    <dialog id="bank-dialog" class="w-full max-w-3xl rounded-lg border border-line p-0 shadow-pop backdrop:bg-ink/40">
        <div class="flex items-center justify-between border-b border-line px-5 py-4"><h2 class="text-base font-semibold text-ink">Add from the question bank</h2><button type="button" class="btn btn-ghost btn-sm" data-dialog-close aria-label="Close"><x-icon name="x" size="4" /></button></div>
        <div class="flex flex-wrap gap-2 border-b border-line px-5 py-3">
            <input type="search" id="bank-q" class="input min-w-0 flex-1" placeholder="Search the questions" aria-label="Search">
            <select id="bank-type" class="input w-44" aria-label="Type"><option value="">All types</option>@foreach (\App\Models\PaperQuestion::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            <label class="flex items-center gap-2 text-sm text-body"><input type="checkbox" id="bank-all" class="checkbox"> Other classes too</label>
        </div>
        <ul id="bank-list" class="max-h-[55vh] divide-y divide-line overflow-y-auto"></ul>
        <div class="flex items-center justify-between gap-2 border-t border-line px-5 py-3"><span id="bank-count" class="text-sm text-muted"></span><button type="button" class="btn btn-primary" id="bank-add" disabled>Add selected</button></div>
    </dialog>
</x-layouts.school>
