@props(['series', 'money' => false, 'tone' => 'brand', 'height' => 'h-48', 'compact' => false])
{{--
    One bar per month. The value sits above each bar in short form (41k, 1.2M); the exact
    amount shows on hover and in a table for screen readers. The latest month is the solid one.
--}}
@php
    $max = max(1, max(array_column($series, 'value')));
    $fmt = fn ($v) => $money ? money($v) : number_format($v);
    $short = function ($v) use ($money) {
        $v = (float) $v;
        if (! $money || abs($v) < 1000) {
            return number_format($v);
        }

        return abs($v) >= 1_000_000 ? rtrim(rtrim(number_format($v / 1_000_000, 1), '0'), '.').'M' : round($v / 1000).'k';
    };
    $solid = $tone === 'info' ? 'bg-info' : 'bg-brand';
    $soft = $tone === 'info' ? 'bg-info/25 group-hover:bg-info/45' : 'bg-brand-soft group-hover:bg-brand/45';
@endphp
<div {{ $attributes }}>
    <div class="flex {{ $height }} items-end gap-1.5 pt-5 sm:gap-2" aria-hidden="true">
        @foreach ($series as $point)
            @php $pct = $point['value'] > 0 ? max(3, round($point['value'] / $max * 100)) : 0; @endphp
            <div class="group flex h-full flex-1 flex-col justify-end" title="{{ $point['label'] }}: {{ $fmt($point['value']) }}">
                <span class="relative block w-full rounded-t-sm {{ $loop->last ? $solid : $soft }} transition-colors" style="height: {{ $pct }}%">
                    @if ($point['value'] > 0)<span class="absolute inset-x-0 bottom-full mb-1 truncate text-center text-[10px] tabular sm:text-[11px] {{ $loop->last ? 'font-semibold text-ink' : 'text-muted' }}">{{ $short($point['value']) }}</span>@endif
                </span>
            </div>
        @endforeach
    </div>
    <div class="mt-2 flex gap-1.5 border-t border-line pt-2 sm:gap-2" aria-hidden="true">
        @foreach ($series as $point)
            <span class="flex-1 truncate text-center text-[10px] text-muted sm:text-xs">{{ $compact ? mb_substr($point['label'], 0, 1) : $point['label'] }}</span>
        @endforeach
    </div>
    <table class="sr-only">
        @foreach ($series as $point)<tr><th>{{ $point['key'] }}</th><td>{{ $fmt($point['value']) }}</td></tr>@endforeach
    </table>
</div>
