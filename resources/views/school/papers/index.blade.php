<x-layouts.school heading="Question papers" subheading="Write papers with their answers, send them for approval, then print the paper and the answer key.">
    <x-slot:actions>
        <a href="{{ route('school.papers.bank') }}" class="btn btn-secondary"><x-icon name="library" size="4" /> Question bank</a>
        @if ($canApprove)<a href="{{ route('school.papers.design') }}" class="btn btn-secondary"><x-icon name="settings" size="4" /> Paper design</a>@endif
        <button type="button" class="btn btn-primary" data-toggle="#new-paper"><x-icon name="plus" size="4" /> New paper</button>
    </x-slot:actions>

    <form id="new-paper" method="POST" action="{{ route('school.papers.store') }}" class="card mb-6" @unless ($errors->any()) hidden @endunless>
        @csrf
        <div class="card-header"><h2 class="card-title">New paper</h2></div>
        @if ($classes->isEmpty())
            <p class="card-body text-sm text-muted">You have no classes yet. Ask the principal to make you a class teacher or add your lessons to the timetable.</p>
        @else
            <div class="card-body grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-form.input name="title" label="Title" required maxlength="150" placeholder="e.g. Mid-term examination 2026" class="sm:col-span-2" />
                <x-form.select name="exam_id" label="Exam (optional)" placeholder="Not for an exam" :options="$exams->pluck('name', 'id')->all()" />
                <x-form.select name="class_id" label="Class" required placeholder="Choose" :options="$classes->pluck('name', 'id')->all()" />
                <x-form.select name="subject_id" label="Subject" required placeholder="Choose" :options="$subjects->pluck('name', 'id')->all()" />
                <x-form.select name="language" label="Paper language" required value="en" :options="\App\Models\QuestionPaper::LANGUAGES" />
                <x-form.input name="paper_date" type="date" label="Date of the paper" />
                <x-form.input name="duration_minutes" type="number" min="5" max="600" step="5" label="Time allowed (minutes)" placeholder="e.g. 120" />
            </div>
            <fieldset class="border-t border-line px-5 py-4">
                <legend class="sr-only">Start from</legend>
                <p class="label">Start from</p>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach (\App\Http\Controllers\School\Academics\PaperController::STARTERS as $key => [$name, $hint])
                        <label class="flex cursor-pointer items-start gap-3 rounded-md border border-line p-3 has-[:checked]:border-brand has-[:checked]:bg-brand-tint">
                            <input type="radio" name="starter" value="{{ $key }}" class="mt-1" @checked(old('starter', 'board') === $key) required>
                            <span><span class="block text-sm font-semibold text-ink">{{ $name }}</span><span class="block text-xs text-muted">{{ $hint }}</span></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div class="flex justify-end gap-2 border-t border-line px-5 py-4">
                <button type="button" class="btn btn-ghost" data-toggle="#new-paper">Cancel</button>
                <button class="btn btn-primary">Start writing</button>
            </div>
        @endif
    </form>

    <nav class="mb-4 flex gap-1 overflow-x-auto border-b border-line" aria-label="Paper status">
        @foreach (['' => 'All'] + \App\Models\QuestionPaper::STATUSES as $value => $label)
            @php $active = ($filters['status'] ?? '') === $value; $n = $value === '' ? $counts->sum() : ($counts[$value] ?? 0); @endphp
            <a href="{{ route('school.papers.index', array_filter([...$filters, 'status' => $value])) }}" class="-mb-px flex shrink-0 items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-semibold whitespace-nowrap {{ $active ? 'border-brand text-ink' : 'border-transparent text-muted hover:text-ink' }}">
                {{ $label }} <span class="rounded bg-chip px-1.5 text-xs text-steel">{{ $n }}</span>
            </a>
        @endforeach
    </nav>

    <div class="card">
        @if ($papers->isEmpty())
            <div class="px-5 py-14 text-center">
                <p class="font-semibold text-ink">{{ array_filter($filters) ? 'No papers match' : 'No papers yet' }}</p>
                <p class="mx-auto mt-1 max-w-md text-sm text-muted">Start a paper, add questions with their right answers, and the answer key is made for you.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Paper</th><th>Class</th><th>Subject</th><th>Date</th><th class="text-right">Marks</th><th>Status</th><th>Written by</th></tr></thead>
                    <tbody>
                        @foreach ($papers as $p)
                            <tr class="relative">
                                <td><a href="{{ route('school.papers.edit', $p) }}" class="font-medium text-ink after:absolute after:inset-0 hover:text-brand-text">{{ $p->title }}</a>@if ($p->exam)<span class="block text-xs text-muted">{{ $p->exam->name }}</span>@endif</td>
                                <td>{{ $p->schoolClass?->name }}</td>
                                <td>{{ $p->subject?->name }}</td>
                                <td class="tabular">{{ $p->paper_date?->format('j M Y') ?? '—' }}</td>
                                <td class="text-right tabular">{{ rtrim(rtrim(number_format((float) $p->total_marks, 2), '0'), '.') }}</td>
                                <td><span class="badge {{ $p->statusBadge() }}">{{ \App\Models\QuestionPaper::STATUSES[$p->status] }}</span></td>
                                <td>{{ $p->author?->name ?? '—' }}<span class="block text-xs text-muted">{{ $p->updated_at->diffForHumans() }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($papers->hasPages())<div class="border-t border-line px-4 py-3">{{ $papers->links() }}</div>@endif
        @endif
    </div>
</x-layouts.school>
