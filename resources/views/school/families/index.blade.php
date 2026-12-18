<x-layouts.school heading="Families" subheading="Brothers and sisters under one family number, with their parents and fees in one place.">
    <x-slot:actions>
        <a href="{{ route('school.students.index') }}" class="btn btn-ghost"><x-icon name="users" size="4" /> Students</a>
        @if ($fees)
            <a href="{{ route('school.fees.family.print', ['month' => today()->format('Y-m')]) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" size="4" /> Family vouchers</a>
        @endif
    </x-slot:actions>

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-stat label="Families" :value="number_format($counts['families'])" icon="home-alt" tone="brand" />
        <x-stat label="With 2 or more children" :value="number_format($counts['multi'])" icon="users" tone="info" />
        <x-stat label="Children in those families" :value="number_format($counts['siblings'])" icon="users" tone="success" />
        @if ($fees)
            <x-stat label="Families with fees due" :value="number_format($counts['owing'])" icon="banknotes" tone="danger" />
        @endif
    </div>

    <form method="GET" class="card mt-6 grid gap-3 p-4 md:grid-cols-[1fr_auto_auto_auto] {{ $fees ? 'xl:grid-cols-[1fr_auto_auto_auto_auto_auto]' : '' }}">
        <label for="q" class="sr-only">Search</label>
        <input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Family no., parent, phone or child" class="input">
        <select name="size" class="input md:w-40" aria-label="Children">
            <option value="">Any size</option>
            @foreach (['1' => '1 child', '2' => '2 children', '3' => '3 children', '4' => '4 or more'] as $v => $l)<option value="{{ $v }}" @selected(($filters['size'] ?? '') === $v)>{{ $l }}</option>@endforeach
        </select>
        @include('school.partials.section-select', ['name' => 'section_id', 'groups' => $groups, 'value' => $filters['section_id'] ?? null, 'placeholder' => 'All classes', 'class' => 'md:w-40'])
        @if ($fees)
            <select name="dues" class="input md:w-36" aria-label="Fees">
                <option value="">All families</option>
                <option value="1" @selected($filters['dues'] ?? false)>Fees due</option>
            </select>
            <select name="sort" class="input md:w-40" aria-label="Sort">
                @foreach (['code' => 'By family no.', 'children' => 'Most children', 'dues' => 'Most fees due'] as $v => $l)<option value="{{ $v }}" @selected(($filters['sort'] ?? 'code') === $v)>{{ $l }}</option>@endforeach
            </select>
        @endif
        <div class="flex gap-2">
            <button class="btn btn-secondary flex-1">Filter</button>
            <a data-no-progress href="{{ route('school.families.export', request()->query()) }}" class="btn btn-ghost" title="Export CSV"><x-icon name="download" size="4" /><span class="sr-only">Export CSV</span></a>
        </div>
    </form>

    <div class="card mt-4">
        @if ($families->isEmpty())
            <div class="flex flex-col items-center px-4 py-16 text-center">
                <span class="grid size-14 place-items-center rounded-full bg-brand-tint text-brand-text"><x-icon name="home-alt" size="7" /></span>
                <p class="mt-4 text-lg font-semibold text-ink">{{ array_filter($filters) ? 'No families match your search' : 'No families yet' }}</p>
                <p class="mt-1 max-w-sm text-sm text-muted">Every student is put in a family when admitted. Children with the same father's phone number share one family.</p>
            </div>
        @else
            <ul class="divide-y divide-line">
                @foreach ($families as $f)
                    <li>
                        <a href="{{ route('school.families.show', $f) }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3 transition hover:bg-canvas">
                            <span class="grid h-10 min-w-14 shrink-0 place-items-center rounded-lg bg-brand-tint px-2 font-mono text-xs font-semibold text-brand-text">{{ $f->code }}</span>
                            <div class="min-w-[12rem] flex-1">
                                <p class="truncate font-semibold text-ink">{{ $f->headName() }}</p>
                                <p class="truncate text-xs text-muted">{{ collect([$f->mainPhone(), $f->city])->filter()->join(' · ') ?: 'No phone' }}</p>
                            </div>
                            <div class="flex min-w-0 flex-[2] flex-wrap gap-1">
                                @forelse ($f->activeStudents as $child)
                                    <span class="badge badge-neutral max-w-full truncate">{{ $child->name }} · {{ $child->schoolClass?->name }}{{ $child->section ? '-'.$child->section->name : '' }}</span>
                                @empty
                                    <span class="text-xs text-muted">No studying children</span>
                                @endforelse
                            </div>
                            <span class="badge {{ $f->active_students_count > 1 ? 'badge-brand' : 'badge-neutral' }} shrink-0">{{ $f->active_students_count }} {{ str('child')->plural($f->active_students_count) }}</span>
                            @if ($fees)
                                <span class="w-28 shrink-0 text-right text-sm font-semibold tabular {{ (float) $f->owed > 0 ? 'text-danger' : 'text-success' }}">{{ (float) $f->owed > 0 ? money($f->owed) : 'Clear' }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($families->hasPages())<div class="border-t border-line px-4 py-3">{{ $families->links() }}</div>@endif
        @endif
    </div>
</x-layouts.school>
