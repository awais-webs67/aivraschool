@php
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $labels = $questionPaper->isUrdu() ? \App\Models\PaperSection::LETTERS_UR : range('a', 'h');
    $tone = fn ($p) => $p === null ? 'bg-chip' : ($p < 40 ? 'bg-danger' : ($p < 70 ? 'bg-warning' : 'bg-success'));
@endphp
<x-layouts.school :heading="'Question analysis: '.$paper->subject?->name.', '.$paper->schoolClass?->name" :subheading="$exam->name.'. '.$sat.' '.\Illuminate\Support\Str::plural('student', $sat).' marked question by question.'">
    <x-slot:actions>
        <a href="{{ route('school.exams.show', $exam) }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> Back</a>
    </x-slot:actions>

    @if ($sections->count() > 1)
        <nav class="mb-4 flex gap-1 overflow-x-auto border-b border-line" aria-label="Section">
            <a href="{{ route('school.exams.question-analysis', [$exam, $paper]) }}" class="-mb-px border-b-2 px-4 py-2.5 text-sm font-semibold whitespace-nowrap {{ $section ? 'border-transparent text-muted hover:text-ink' : 'border-brand text-ink' }}">Whole class</a>
            @foreach ($sections as $s)
                <a href="{{ route('school.exams.question-analysis', [$exam, $paper, 'section' => $s->id]) }}" class="-mb-px border-b-2 px-4 py-2.5 text-sm font-semibold whitespace-nowrap {{ $section?->id === $s->id ? 'border-brand text-ink' : 'border-transparent text-muted hover:text-ink' }}">Section {{ $s->name }}</a>
            @endforeach
        </nav>
    @endif

    @if ($sat === 0)
        <div class="card px-5 py-14 text-center">
            <p class="font-semibold text-ink">No marks by question yet</p>
            <p class="mx-auto mt-1 max-w-md text-sm text-muted">Open the paper from the exam and choose <span class="font-medium">Marks by question</span>. This page then shows which questions and chapters students found hard.</p>
        </div>
    @else
        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <section class="card min-w-0">
                <div class="card-header"><h2 class="card-title">Questions</h2><span class="text-xs text-muted">Red: under 40% of the marks on average</span></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Q</th><th>Question</th><th class="text-right">Average</th><th class="w-40">Score</th><th class="text-right">Full marks</th></tr></thead>
                        <tbody>
                            @foreach ($questions as $r)
                                @php $q = $r['q']; @endphp
                                <tr>
                                    <td class="font-semibold text-ink tabular">{{ $r['number'] }}</td>
                                    <td class="min-w-64">
                                        <p class="text-ink" @if ($questionPaper->isUrdu()) dir="rtl" @endif>{{ \App\Support\RichText::text($q->body, 140) }}</p>
                                        <p class="mt-0.5 text-xs text-muted">{{ \App\Models\PaperQuestion::TYPES[$q->type] }}@if ($q->chapter), {{ $q->chapter }}@endif, out of {{ $fmt($q->marks) }}@if ($r['answered'] < $sat), attempted by {{ $r['answered'] }}@endif</p>
                                        @if ($q->type === 'mcq' && $r['answered'])
                                            @php $right = $q->correctIndex(); $none = $r['choices']['none'] ?? 0; @endphp
                                            <p class="mt-1 flex flex-wrap gap-1.5 text-xs">
                                                @foreach ($q->options ?? [] as $i => $o)
                                                    @continue(trim(strip_tags($o['html'] ?? '', '<img>')) === '' && empty($o['correct']))
                                                    <span class="rounded px-1.5 py-0.5 {{ $i === $right ? 'bg-success-tint font-semibold text-success' : (($r['choices'][$i] ?? 0) > ($r['choices'][$right] ?? 0) ? 'bg-danger-tint text-danger' : 'bg-chip text-steel') }}" title="{{ \App\Support\RichText::text($o['html'] ?? '', 60) }}">({{ $labels[$i] ?? $i + 1 }}) {{ $r['choices'][$i] ?? 0 }}</span>
                                                @endforeach
                                                @if ($none)<span class="rounded bg-chip px-1.5 py-0.5 text-steel">blank {{ $none }}</span>@endif
                                            </p>
                                        @endif
                                    </td>
                                    <td class="text-right tabular">{{ $r['avg'] === null ? '—' : $fmt(round($r['avg'], 2)) }}</td>
                                    <td>@if ($r['percent'] !== null)<div class="flex items-center gap-2"><span class="h-2 flex-1 overflow-hidden rounded-full bg-chip"><span class="block h-full {{ $tone($r['percent']) }}" style="width: {{ $r['percent'] }}%"></span></span><span class="w-9 text-right text-xs tabular">{{ $r['percent'] }}%</span></div>@endif</td>
                                    <td class="text-right tabular">{{ $r['full'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <aside class="space-y-6">
                <section class="card">
                    <div class="card-header"><h2 class="card-title">Chapters</h2><span class="text-xs text-muted">weakest first</span></div>
                    <ul class="divide-y divide-line">
                        @foreach ($chapters as $c)
                            <li class="px-5 py-3">
                                <div class="flex justify-between gap-3 text-sm"><span class="text-ink">{{ $c['chapter'] }}</span><span class="font-semibold tabular">{{ $c['percent'] === null ? '—' : $c['percent'].'%' }}</span></div>
                                @if ($c['percent'] !== null)<span class="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-chip"><span class="block h-full {{ $tone($c['percent']) }}" style="width: {{ $c['percent'] }}%"></span></span>@endif
                                <p class="mt-1 text-xs text-muted">{{ $c['questions'] }} {{ \Illuminate\Support\Str::plural('question', $c['questions']) }}</p>
                            </li>
                        @endforeach
                    </ul>
                    @if ($chapters->count() === 1 && $chapters->first()['chapter'] === '—')<p class="border-t border-line px-5 py-3 text-xs text-muted">Add a chapter to each question in the paper to see how each chapter went.</p>@endif
                </section>
            </aside>
        </div>
    @endif
</x-layouts.school>
