<x-layouts.school heading="Staff" subheading="Who teaches each subject in each class. Teachers then see those classes for attendance, diary and marks.">
    @include('school.staff._nav')

    @if ($sections->isEmpty())
        <div class="card px-4 py-14 text-center">
            <p class="font-semibold text-ink">No classes yet</p>
            <p class="mt-1 text-sm text-muted">Add classes and sections first.</p>
            <a href="{{ route('school.setup.classes') }}" class="btn btn-primary mt-5">Add classes</a>
        </div>
    @elseif ($teachers->isEmpty())
        <div class="card px-4 py-14 text-center">
            <p class="font-semibold text-ink">No staff yet</p>
            <p class="mt-1 text-sm text-muted">Add your teachers first.</p>
            <a href="{{ route('school.staff.create') }}" class="btn btn-primary mt-5">Add staff</a>
        </div>
    @else
        <div class="grid items-start gap-6 lg:grid-cols-[15rem_1fr]">
            {{-- Sections: a list on large screens, a menu on phones --}}
            <form method="GET" class="lg:hidden">
                <label for="pick-section" class="label">Class</label>
                <select id="pick-section" name="section" class="input" onchange="this.form.submit()">
                    @foreach ($sections as $s)
                        <option value="{{ $s->id }}" @selected($s->id === $section->id)>{{ $s->label() }} ({{ $done[$s->id] }}/{{ $s->schoolClass?->subjects->count() }})</option>
                    @endforeach
                </select>
                <noscript><button class="btn btn-secondary mt-2">Open</button></noscript>
            </form>
            <nav class="card hidden overflow-hidden lg:block" aria-label="Classes">
                <ul class="max-h-[70vh] divide-y divide-line overflow-y-auto">
                    @foreach ($sections as $s)
                        @php $total = $s->schoolClass?->subjects->count() ?? 0; @endphp
                        <li>
                            <a href="{{ route('school.staff.teaching', ['section' => $s->id]) }}" @if ($s->id === $section->id) aria-current="page" @endif
                               class="flex items-center justify-between gap-2 px-4 py-2.5 text-sm hover:bg-canvas aria-[current=page]:bg-brand-tint aria-[current=page]:font-semibold aria-[current=page]:text-ink">
                                <span class="truncate">{{ $s->label() }}</span>
                                <span class="shrink-0 text-xs {{ $total && $done[$s->id] >= $total ? 'text-success' : 'text-muted' }}">
                                    @if ($total && $done[$s->id] >= $total)<x-icon name="check" size="4" />@else{{ $done[$s->id] }}/{{ $total }}@endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <form method="POST" action="{{ route('school.staff.teaching.update', $section) }}" class="card">
                @csrf
                @method('PUT')
                <div class="card-header">
                    <div>
                        <h2 class="card-title">{{ $section->label() }}</h2>
                        <p class="mt-0.5 text-sm text-muted">The class teacher may work on every subject; pick a teacher for the rest.</p>
                    </div>
                </div>
                <div class="card-body border-b border-line">
                    <x-form.select name="class_teacher_id" label="Class teacher" :options="$teachers" :value="$section->class_teacher_id" placeholder="No class teacher" hint="Takes attendance and can enter every subject's marks and diary." />
                </div>
                @php $subjects = $section->schoolClass?->subjects ?? collect(); @endphp
                @if ($subjects->isEmpty())
                    <div class="px-5 py-10 text-center text-sm text-muted">
                        <p class="font-semibold text-ink">No subjects for {{ $section->schoolClass?->name }} yet</p>
                        <p class="mt-1">Tick the subjects each class studies, then come back.</p>
                        <a href="{{ route('school.setup.subjects') }}" class="btn btn-secondary btn-sm mt-4">Subjects of each class</a>
                    </div>
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($subjects as $subject)
                            <li class="grid items-center gap-2 px-5 py-3 sm:grid-cols-[12rem_1fr]">
                                <label for="teacher-{{ $subject->id }}" class="font-medium text-ink">{{ $subject->name }}</label>
                                <select id="teacher-{{ $subject->id }}" name="teacher[{{ $subject->id }}]" class="input">
                                    <option value="">{{ $section->class_teacher_id ? 'Class teacher' : 'Not set' }}</option>
                                    @foreach ($teachers as $id => $label)<option value="{{ $id }}" @selected((int) ($current[$subject->id] ?? 0) === (int) $id)>{{ $label }}</option>@endforeach
                                </select>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div class="flex justify-end border-t border-line px-5 py-4"><button class="btn btn-primary">Save and next class</button></div>
            </form>
        </div>
    @endif
</x-layouts.school>
