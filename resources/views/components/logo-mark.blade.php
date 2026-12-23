@php $id = 'av'.substr(md5(uniqid('', true)), 0, 6); @endphp
{{-- AivraSol mark: an "A" whose crossbar is a rising stroke, in the brand blues --}}
<svg viewBox="0 0 48 48" aria-hidden="true" {{ $attributes }}>
    <defs>
        <linearGradient id="{{ $id }}" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#5B93FF" />
            <stop offset="1" stop-color="#1F5CE6" />
        </linearGradient>
    </defs>
    <path d="M7.5 41 21 8.6c1.1-2.7 4.9-2.7 6 0L40.5 41" fill="none" stroke="url(#{{ $id }})" stroke-width="6.2" stroke-linecap="round" stroke-linejoin="round" />
    <path d="M14 33.5c6.4-1.2 13.4-4.6 20-10.8" fill="none" stroke="url(#{{ $id }})" stroke-width="4.4" stroke-linecap="round" />
    <circle cx="36.2" cy="21" r="3.1" fill="#5B93FF" />
</svg>
