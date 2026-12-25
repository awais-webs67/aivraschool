<x-layouts.school :heading="$exam->name.': marks sheet'" :subheading="$section->label().', '.$students->count().' '.str('student')->plural($students->count())">
    <x-slot:actions>
        <a href="{{ route('school.exams.show', $exam) }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> {{ $exam->name }}</a>
        <a href="{{ route('school.exams.results', [$exam, $section]) }}" class="btn btn-secondary">Result sheet</a>
    </x-slot:actions>

    @if ($locked)
        <div class="alert alert-warning mb-4"><x-icon name="lock" class="mt-px" /><p>Marks of this exam are locked. Ask the principal to unlock them to make changes.</p></div>
    @endif

    @if ($students->isEmpty())
        <div class="card px-4 py-14 text-center text-sm text-muted">No students in {{ $section->label() }}.</div>
    @else
        <form method="POST" action="{{ route('school.exams.sheet.update', [$exam, $section]) }}" class="card" data-marks-sheet data-no-live-check>
            @csrf
            @method('PUT')
            <div class="card-header flex-wrap gap-2">
                <p class="text-sm text-muted">Type marks, or <span class="font-semibold text-ink">A</span> for absent. <span class="hidden sm:inline">Enter or ↓ goes to the next student, → to the next subject.</span></p>
            </div>
            <div class="max-h-[70vh] overflow-auto">
                <table class="w-full border-separate border-spacing-0 text-sm">
                    <thead class="sticky top-0 z-[2]">
                        <tr>
                            <th scope="col" class="sticky left-0 z-[3] border-b border-line bg-canvas px-4 py-2.5 text-left font-semibold text-muted">Student</th>
                            @foreach ($papers as $paper)
                                <th scope="col" class="border-b border-line bg-canvas px-2 py-2.5 text-center">
                                    <span class="block text-xs font-semibold whitespace-nowrap text-ink">{{ $paper->subject?->name }}</span>
                                    <span class="block text-[11px] font-normal text-muted">/ {{ (float) $paper->max_marks }}@if ($paper->question_paper_id), by question @endif</span>
                                </th>
                            @endforeach
                            <th scope="col" class="sticky right-0 z-[3] border-b border-l border-line bg-canvas px-4 py-2.5 text-right whitespace-nowrap">
                                <span class="block text-xs font-semibold text-ink">Total</span>
                                <span class="block text-[11px] font-normal text-muted">/ {{ (float) $papers->sum('max_marks') }}</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($students as $r => $student)
                            <tr class="group" data-row>
                                <th scope="row" class="sticky left-0 z-[1] border-b border-line bg-white px-4 py-1.5 text-left font-normal group-hover:bg-canvas">
                                    <span class="block max-w-[11rem] truncate font-medium text-ink">{{ $student->name }}</span>
                                    <span class="block text-xs text-muted">{{ $student->roll_no ? 'Roll '.$student->roll_no : $student->admission_no }}</span>
                                </th>
                                @foreach ($papers as $c => $paper)
                                    @php
                                        $key = $paper->id.'-'.$student->id;
                                        $readOnly = $locked || $paper->question_paper_id || isset($byQuestion[$key]);
                                        $field = "cell.{$paper->id}.{$student->id}";
                                    @endphp
                                    <td class="border-b border-line px-1.5 py-1.5 text-center group-hover:bg-canvas">
                                        <input @unless ($readOnly) name="cell[{{ $paper->id }}][{{ $student->id }}]" @endunless
                                               value="{{ old($field, $values[$key] ?? '') }}" data-max="{{ (float) $paper->max_marks }}" data-r="{{ $r }}" data-c="{{ $c }}"
                                               inputmode="decimal" autocomplete="off" maxlength="6" aria-label="{{ $student->name }}, {{ $paper->subject?->name }}"
                                               @if ($readOnly) readonly title="{{ $locked ? 'Locked' : 'Entered question by question' }}" @endif
                                               class="input h-9 w-16 px-1 text-center tabular-nums {{ $readOnly ? 'bg-canvas text-muted' : '' }} {{ $errors->has($field) ? 'input-error' : '' }}">
                                    </td>
                                @endforeach
                                <td class="sticky right-0 z-[1] border-b border-l border-line bg-white px-4 py-1.5 text-right font-semibold whitespace-nowrap tabular-nums text-ink group-hover:bg-canvas" data-total></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @unless ($locked)
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-4">
                    <p class="text-xs text-muted">An empty box means not entered yet. Marks above the maximum are flagged before saving.</p>
                    <button class="btn btn-primary">Save marks</button>
                </div>
            @endunless
        </form>
    @endif
</x-layouts.school>
