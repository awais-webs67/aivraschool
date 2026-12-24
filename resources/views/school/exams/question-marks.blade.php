@php
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $sheetJs = [
        'sets' => $sets,
        'max' => (float) $paper->max_marks,
        'keys' => $keys,
        'sections' => collect($sheet)->map(fn ($p) => ['id' => $p['section']->id, 'attempt' => $p['section']->attempt, 'letters' => $p['letters'], 'questions' => collect($p['questions'])->pluck('id')->all()])->all(),
    ];
@endphp
<x-layouts.school :heading="$paper->subject?->name.', '.$section->label().': marks by question'" :subheading="$exam->name.', out of '.(float) $paper->max_marks" :assets="['resources/js/question-marks.js']">
    <x-slot:actions>
        <a href="{{ route('school.exams.show', $exam) }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> Back</a>
        <a href="{{ route('school.exams.question-analysis', [$exam, $paper, 'section' => $section->id]) }}" class="btn btn-secondary"><x-icon name="chart" size="4" /> Question analysis</a>
        <a href="{{ route('school.exams.marks', [$exam, $paper, $section]) }}" class="btn btn-secondary">Totals only</a>
    </x-slot:actions>

    @if ($errors->has('marks'))
        <div class="alert alert-danger mb-4"><x-icon name="alert" class="mt-px" /><div><p class="font-semibold">Nothing was saved. Fix these first:</p><ul class="mt-1 list-disc ps-5">@foreach ($errors->get('marks') as $e)<li>{{ $e }}</li>@endforeach</ul></div></div>
    @endif
    @if ($locked)<div class="alert alert-info mb-4"><x-icon name="lock" class="mt-px" /><p>Marks are locked.</p></div>@endif

    <details class="card mb-4 group" @if ($students->isNotEmpty() && $marks->isEmpty()) open @endif>
        <summary class="card-header cursor-pointer list-none"><h2 class="card-title">How to enter</h2><x-icon name="chevron-down" size="4" class="transition group-open:rotate-180" /></summary>
        <ul class="card-body list-disc space-y-1 ps-9 text-sm text-body">
            @if (collect($sheet)->contains('letters', true))
                <li><span class="font-medium text-ink">Multiple-choice sections:</span> type the letters the student chose, in the order of their paper, e.g. <span class="font-mono">bcadb</span> or <span class="font-mono">b c a d b</span>. Use <span class="font-mono">-</span> for a question left blank. Marks are worked out from the answer key.</li>
            @endif
            @if ($sets > 1)<li><span class="font-medium text-ink">Sets:</span> choose the set printed on the student's paper first. Each set's letters are checked against that set's key.</li>@endif
            <li><span class="font-medium text-ink">Other questions:</span> type the marks given. Leave a box empty if the question was not attempted. "Attempt any" sections count only the best answers.</li>
            <li>The total goes to the result sheet and report cards. Press Enter to move down to the next student.</li>
        </ul>
    </details>

    @if ($students->isEmpty())
        <div class="card px-4 py-14 text-center text-sm text-muted">No students in this section.</div>
    @else
        <form method="POST" action="{{ route('school.exams.question-marks.update', [$exam, $paper, $section]) }}" class="card" data-marks-sheet data-no-live-check>
            @csrf
            @method('PUT')
            <script type="application/json" data-sheet>{!! json_encode($sheetJs, JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead class="bg-canvas text-xs text-steel">
                        <tr>
                            <th rowspan="2" class="sticky left-0 z-10 min-w-44 border-b border-line bg-canvas px-4 py-2 text-left font-semibold">Student</th>
                            @if ($sets > 1)<th rowspan="2" class="border-b border-line px-2 py-2 font-semibold">Set</th>@endif
                            <th rowspan="2" class="border-b border-line px-2 py-2 font-semibold">Absent</th>
                            @foreach ($sheet as $part)
                                <th colspan="{{ $part['letters'] ? 1 : count($part['questions']) }}" class="border-b border-l border-line px-2 py-1.5 text-center font-semibold whitespace-nowrap">
                                    {{ $part['section']->title }}@if ($part['section']->attempt) <span class="font-normal text-muted">(any {{ $part['section']->attempt }})</span>@endif
                                </th>
                            @endforeach
                            <th rowspan="2" class="border-b border-l border-line px-3 py-2 text-right font-semibold">Total<span class="block font-normal text-muted">/ {{ $fmt($paper->max_marks) }}</span></th>
                            <th rowspan="2" class="border-b border-line px-3 py-2 text-left font-semibold">Remark</th>
                        </tr>
                        <tr>
                            @foreach ($sheet as $part)
                                @if ($part['letters'])
                                    <th class="border-b border-l border-line px-2 py-1 font-normal whitespace-nowrap">Q{{ $part['questions'][0]['number'] }}–{{ end($part['questions'])['number'] }} letters</th>
                                @else
                                    @foreach ($part['questions'] as $q)
                                        <th class="border-b border-line px-1 py-1 text-center font-normal whitespace-nowrap {{ $loop->first ? 'border-l' : '' }}">Q{{ $q['number'] }}<span class="block text-muted">/{{ $fmt($q['marks']) }}</span></th>
                                    @endforeach
                                @endif
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($students as $s)
                            @php $m = $marks[$s->id] ?? null; $mine = $saved[$s->id] ?? collect(); $absent = (bool) old('absent.'.$s->id, $m?->is_absent); @endphp
                            <tr data-student="{{ $s->id }}" class="hover:bg-canvas/60">
                                <th scope="row" class="sticky left-0 z-10 max-w-52 truncate bg-white px-4 py-1.5 text-left font-medium text-ink">{{ $s->roll_no ? $s->roll_no.'. ' : '' }}{{ $s->name }}</th>
                                @if ($sets > 1)
                                    <td class="px-1.5 py-1"><select name="set[{{ $s->id }}]" class="input w-16 px-2 py-1 text-sm" data-set aria-label="Set of {{ $s->name }}" @disabled($locked)>
                                        @foreach (range(0, $sets - 1) as $i)<option value="{{ chr(65 + $i) }}" @selected(old('set.'.$s->id, $m?->paper_set ?? 'A') === chr(65 + $i))>{{ chr(65 + $i) }}</option>@endforeach
                                    </select></td>
                                @endif
                                <td class="px-2 py-1 text-center"><input type="checkbox" name="absent[{{ $s->id }}]" value="1" class="checkbox" data-absent @checked($absent) @disabled($locked) aria-label="{{ $s->name }} was absent"></td>
                                @foreach ($sheet as $part)
                                    @if ($part['letters'])
                                        <td class="border-l border-line px-1.5 py-1"><input type="text" name="letters[{{ $s->id }}][{{ $part['section']->id }}]" value="{{ old('letters.'.$s->id.'.'.$part['section']->id, $letters[$s->id][$part['section']->id] ?? '') }}"
                                            class="input min-w-36 px-2 py-1 font-mono text-sm tracking-widest lowercase" style="width: {{ max(9, count($part['questions']) * 1.05 + 2) }}ch" maxlength="300" autocomplete="off" spellcheck="false" inputmode="text"
                                            data-letters="{{ $part['section']->id }}" data-cell aria-label="{{ $s->name }}, {{ $part['section']->title }}, letters chosen" @disabled($locked)></td>
                                    @else
                                        @foreach ($part['questions'] as $q)
                                            @php $v = old('q.'.$s->id.'.'.$q['id'], $mine[$q['id']] ?? null); @endphp
                                            <td class="px-1 py-1 {{ $loop->first ? 'border-l border-line' : '' }}"><input type="number" name="q[{{ $s->id }}][{{ $q['id'] }}]" value="{{ $v }}" min="0" max="{{ $q['marks'] }}" step="0.25" inputmode="decimal"
                                                class="input w-14 px-1.5 py-1 text-center text-sm tabular" data-q="{{ $q['id'] }}" data-max="{{ $q['marks'] }}" data-cell aria-label="{{ $s->name }}, Q{{ $q['number'] }} out of {{ $fmt($q['marks']) }}" @disabled($locked)></td>
                                        @endforeach
                                    @endif
                                @endforeach
                                <td class="border-l border-line px-3 py-1 text-right font-semibold text-ink tabular" data-total>{{ $m?->marks !== null ? $fmt($m->marks) : ($m?->is_absent ? 'Absent' : '—') }}</td>
                                <td class="px-1.5 py-1"><input type="text" name="remarks[{{ $s->id }}]" value="{{ old('remarks.'.$s->id, $m?->remarks) }}" maxlength="150" class="input min-w-36 px-2 py-1 text-sm" aria-label="Remark for {{ $s->name }}" @disabled($locked)></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @unless ($locked)
                <div class="sticky bottom-0 flex items-center justify-between gap-3 border-t border-line bg-white px-5 py-4">
                    <p class="text-sm text-muted" data-sheet-summary></p>
                    <button class="btn btn-primary">Save marks</button>
                </div>
            @endunless
        </form>
    @endif
</x-layouts.school>
