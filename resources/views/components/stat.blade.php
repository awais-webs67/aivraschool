@props(['label', 'value', 'icon' => 'chart', 'tone' => 'brand', 'hint' => null])
{{-- One figure. Several in a grid read as a single strip with dividers (see .stat in app.css). Tone colours the figure only when it is a warning or good news. --}}
@php
    $figure = ['danger' => 'text-danger', 'success' => 'text-success', 'warning' => 'text-warning'][$tone] ?? 'text-ink';
@endphp
<div {{ $attributes->merge(['class' => 'stat min-w-0']) }}>
    <p class="flex items-center gap-1.5 text-sm text-muted"><x-icon :name="$icon" size="4" class="text-muted/80" /> <span class="truncate">{{ $label }}</span></p>
    <p class="tabular mt-1 text-xl leading-tight font-semibold break-words sm:text-2xl {{ $figure }}">{{ $value }}</p>
    @if ($hint)
        <p class="mt-1 text-xs text-muted">{{ $hint }}</p>
    @endif
</div>
