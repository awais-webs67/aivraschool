<x-layouts.school heading="Diary sheet" :subheading="$section->label().', '.$date->format('l, d M Y')">
    <x-slot:actions>
        <a href="{{ route('school.homework.index', ['date' => $date->toDateString()]) }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> All diary</a>
    </x-slot:actions>

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div>
            <label for="sheet-section" class="label">Class</label>
            <select id="sheet-section" name="section" class="input w-48">
                @foreach ($sections as $s)<option value="{{ $s->id }}" @selected($s->id === $section->id)>{{ $s->label() }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="sheet-date" class="label">Date</label>
            <input id="sheet-date" type="date" name="date" value="{{ $date->toDateString() }}" class="input w-auto">
        </div>
        <button class="btn btn-secondary">Open</button>
    </form>

    <form method="POST" action="{{ route('school.homework.sheet.save') }}" class="card max-w-4xl">
        @csrf
        @method('PUT')
        <input type="hidden" name="section_id" value="{{ $section->id }}">
        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
        <div class="card-header">
            <div>
                <h2 class="card-title">{{ $section->label() }}</h2>
                <p class="mt-0.5 text-sm text-muted">One line per subject. Leave a line empty when there is nothing; clearing a line removes it.</p>
            </div>
        </div>
        @error('line.*')<p class="error px-5 pt-3">{{ $message }}</p>@enderror

        @if ($subjects->isEmpty() && ! $general)
            <p class="px-5 py-10 text-center text-sm text-muted">You don't teach a subject in this class.</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($subjects as $subject)
                    <li class="grid items-center gap-1.5 px-5 py-3 sm:grid-cols-[11rem_1fr] sm:gap-4">
                        <label for="line-{{ $subject->id }}" class="flex items-center gap-2 text-sm font-semibold text-ink">
                            {{ $subject->name }}
                            @if (isset($entries[$subject->id]))<x-icon name="check" size="4" class="text-success" /><span class="sr-only">(written)</span>@endif
                        </label>
                        <input id="line-{{ $subject->id }}" name="line[{{ $subject->id }}]" maxlength="150" class="input" autocomplete="off"
                               value="{{ old('line.'.$subject->id, $entries[$subject->id]->title ?? '') }}" placeholder="e.g. Exercise 4.2, Q1–5">
                    </li>
                @endforeach
                @if ($general)
                    <li class="grid items-center gap-1.5 bg-canvas/60 px-5 py-3 sm:grid-cols-[11rem_1fr] sm:gap-4">
                        <label for="line-0" class="text-sm font-semibold text-ink">General <span class="block text-xs font-normal text-muted">Note to all parents</span></label>
                        <input id="line-0" name="line[0]" maxlength="150" class="input" autocomplete="off"
                               value="{{ old('line.0', $entries[0]->title ?? '') }}" placeholder="e.g. Bring colours tomorrow">
                    </li>
                @endif
            </ul>
            <div class="flex flex-wrap items-end justify-between gap-3 border-t border-line px-5 py-4">
                <div>
                    <label for="due_date" class="label">Hand in by <span class="font-normal text-muted">(optional)</span></label>
                    <input id="due_date" type="date" name="due_date" value="{{ old('due_date') }}" min="{{ $date->toDateString() }}" class="input w-auto">
                    @error('due_date')<p class="error">{{ $message }}</p>@enderror
                </div>
                <button class="btn btn-primary">Save diary</button>
            </div>
        @endif
    </form>
    <p class="mt-3 max-w-4xl text-xs text-muted">Need an attachment, class notes or a lesson plan? Use <a href="{{ route('school.homework.index', ['date' => $date->toDateString()]) }}" class="font-semibold text-brand-text">Add diary</a> on the diary page.</p>
</x-layouts.school>
