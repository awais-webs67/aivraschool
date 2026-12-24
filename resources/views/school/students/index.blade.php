@php $canManage = auth('school')->user()->allows('students.manage'); @endphp
<x-layouts.school heading="Students" :subheading="$limit ? number_format($counts['active']).' of '.number_format($limit).' students on your plan.' : 'All students of your school.'">
    @include('school.students._nav')

    @if ($canManage)
        <x-slot:actions>
            <a href="{{ route('school.students.promote') }}" class="btn btn-secondary"><x-icon name="arrow-right" size="4" /> Promote</a>
            <a href="{{ route('school.students.import') }}" class="btn btn-secondary"><x-icon name="upload" size="4" /> Import</a>
            <a href="{{ route('school.students.create') }}" class="btn btn-primary"><x-icon name="plus" size="4" /> Admit student</a>
        </x-slot:actions>
    @endif

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-stat label="Students" :value="number_format($counts['active'])" icon="users" tone="brand" />
        <x-stat label="Boys" :value="number_format($counts['boys'])" icon="users" tone="info" />
        <x-stat label="Girls" :value="number_format($counts['girls'])" icon="users" tone="neutral" />
        <x-stat label="New this month" :value="number_format($counts['new'])" icon="plus" tone="neutral" />
    </div>

    <form method="GET" class="mt-6 grid gap-3 md:grid-cols-[1fr_auto_auto_auto_auto]">
        <label for="q" class="sr-only">Search</label>
        <input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, admission no., father, phone or family no." class="input">
        @include('school.partials.section-select', ['name' => 'section_id', 'groups' => $groups, 'value' => $filters['section_id'] ?? null, 'placeholder' => 'All classes', 'class' => 'md:w-44'])
        <select name="gender" class="input md:w-32" aria-label="Gender">
            <option value="">Boys & girls</option>
            @foreach (\App\Models\Student::GENDERS as $v => $l)<option value="{{ $v }}" @selected(($filters['gender'] ?? '') === $v)>{{ $l }}</option>@endforeach
        </select>
        <select name="status" class="input md:w-36" aria-label="Status">
            @foreach ([...\App\Models\Student::STATUSES, 'all' => 'All'] as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? 'active') === $v)>{{ $l }}</option>@endforeach
        </select>
        <div class="flex gap-2">
            <button class="btn btn-secondary flex-1">Filter</button>
            <a data-no-progress href="{{ route('school.students.export', request()->query()) }}" class="btn btn-ghost" title="Export CSV"><x-icon name="download" size="4" /><span class="sr-only">Export CSV</span></a>
        </div>
    </form>

    <div class="card mt-4">
        @if ($students->isEmpty())
            <div class="flex flex-col items-center px-4 py-16 text-center">
                <span class="grid size-14 place-items-center rounded-full bg-brand-tint text-brand-text"><x-icon name="users" size="7" /></span>
                <p class="mt-4 text-lg font-semibold text-ink">{{ array_filter($filters) ? 'No students match your search' : 'No students yet' }}</p>
                @if ($canManage && ! array_filter($filters))
                    <p class="mt-1 max-w-sm text-sm text-muted">Admit students one by one, or import your whole list from Excel in one go.</p>
                    <div class="mt-5 flex flex-wrap justify-center gap-2">
                        <a href="{{ route('school.students.import') }}" class="btn btn-secondary"><x-icon name="upload" size="4" /> Import from Excel</a>
                        <a href="{{ route('school.students.create') }}" class="btn btn-primary"><x-icon name="plus" size="4" /> Admit student</a>
                    </div>
                @endif
            </div>
        @else
            {{-- Phones: a simple list --}}
            <ul class="divide-y divide-line md:hidden">
                @foreach ($students as $s)
                    <li>
                        <a href="{{ route('school.students.show', $s) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-canvas">
                            @include('school.students._avatar', ['s' => $s, 'size' => 'size-9'])
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium text-ink">{{ $s->name }}</span>
                                <span class="block truncate text-xs text-muted">{{ $s->classLabel() }}, {{ $s->admission_no }}</span>
                            </span>
                            @if ($s->status !== 'active')<span class="badge badge-neutral">{{ \App\Models\Student::STATUSES[$s->status] }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
            {{-- Larger screens: a table --}}
            <div class="table-wrap hidden md:block">
                <table class="table">
                    <thead><tr><th>Student</th><th>Admission no.</th><th>Class</th><th>Roll</th><th>Father / guardian</th><th>Phone</th><th><span class="sr-only">Status</span></th></tr></thead>
                    <tbody>
                        @foreach ($students as $s)
                            <tr class="relative">
                                <td>
                                    <a href="{{ route('school.students.show', $s) }}" class="flex items-center gap-3 font-medium text-ink after:absolute after:inset-0 hover:text-brand-text">
                                        @include('school.students._avatar', ['s' => $s, 'size' => 'size-8 text-xs'])
                                        <span class="truncate">{{ $s->name }}</span>
                                    </a>
                                </td>
                                <td class="tabular">{{ $s->admission_no }}</td>
                                <td>{{ $s->classLabel() }}</td>
                                <td class="tabular">{{ $s->roll_no ?: '—' }}</td>
                                <td>{{ $s->father_name ?: $s->guardian_name ?: '—' }}</td>
                                <td class="tabular">{{ $s->parentPhone() ?: '—' }}</td>
                                <td class="text-right">@if ($s->status !== 'active')<span class="badge badge-neutral">{{ \App\Models\Student::STATUSES[$s->status] }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($students->hasPages())<div class="border-t border-line px-4 py-3">{{ $students->links() }}</div>@endif
        @endif
    </div>
</x-layouts.school>
