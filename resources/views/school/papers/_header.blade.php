{{-- The top of a printed paper or key. Needs $paper, $school, $layout, $w, $time, $fmt, $set (or null) and $subtitle. --}}
@php
    $meta = collect([
        [$w['class'], $paper->schoolClass?->name],
        [$w['subject'], $paper->subject?->name],
        [$w['time'], $time],
        [$w['total'], $fmt($paper->total_marks)],
        [$w['date'], $paper->paper_date?->format('d-m-Y')],
    ])->filter(fn ($m) => filled($m[1]));
@endphp
<header class="{{ $layout['header'] === 'boxed' ? 'border-2 border-black p-3' : '' }}">
    <div class="flex items-center gap-3 {{ $layout['header'] === 'compact' ? '' : 'flex-col text-center' }}">
        @if ($layout['show_logo'])<x-school-badge :school="$school" size="{{ $layout['header'] === 'compact' ? 'md' : 'lg' }}" />@endif
        <div class="{{ $layout['header'] === 'compact' ? 'flex-1' : '' }}">
            <p class="text-[1.45em] leading-tight font-bold">{{ $school->name }}</p>
            @if ($layout['header'] !== 'compact' && ($school->address || $school->city))<p class="text-[.85em]">{{ collect([$school->address, $school->city])->filter()->join(', ') }}</p>@endif
            <p class="mt-1 text-[1.15em] font-semibold">{{ $paper->title }}@if ($paper->exam && ! str_contains(mb_strtolower($paper->title), mb_strtolower($paper->exam->name))) <span class="font-normal">({{ $paper->exam->name }})</span>@endif</p>
            @if ($subtitle)<p class="mt-0.5 text-[1.05em] font-bold tracking-wide uppercase">{{ $subtitle }}</p>@endif
        </div>
        @if ($set && $layout['sets'] > 1)<span class="border-2 border-black px-3 py-1 text-[1.1em] font-bold">{{ $w['set'] }} {{ $set }}</span>@endif
    </div>
    <div class="mt-2 flex flex-wrap justify-between gap-x-6 gap-y-1 border-y border-black py-1 text-[.95em] font-semibold">
        @foreach ($meta as [$label, $value])<span>{{ $label }}: <span class="font-normal">{{ $value }}</span></span>@endforeach
    </div>
    @if (! empty($showFields) && $layout['fields'])
        <div class="mt-2 grid grid-cols-2 gap-x-8 gap-y-2 text-[.95em]">
            @foreach ($layout['fields'] as $field)<span>{{ $w['fields'][$field] ?? $field }}: <span class="field-line"></span></span>@endforeach
        </div>
    @endif
</header>
