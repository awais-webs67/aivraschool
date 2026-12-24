@props(['dark' => false, 'tagline' => false, 'mark' => false])
{{-- Skooline logo: the mark and the wordmark, with "by AivraSol" under it when tagline is set --}}
<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center gap-2.5']) }}>
    <x-logo-mark :dark="$dark" class="size-9 shrink-0" />
    @unless ($mark)
        <span class="flex flex-col">
            <x-logo-wordmark class="h-[1.3rem] w-auto {{ $dark ? 'text-white' : 'text-navy' }}" />
            @if ($tagline)
                <span class="mt-1 text-[11px] leading-none {{ $dark ? 'text-white/60' : 'text-muted' }}">by AivraSol</span>
            @endif
        </span>
    @endunless
</span>
