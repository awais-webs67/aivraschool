@props(['dark' => false, 'tagline' => false, 'mark' => false])
{{-- AivraSol logo: the "A" mark and the wordmark, with "School Management System" under it when tagline is set --}}
<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center gap-2.5']) }}>
    <x-logo-mark class="size-9 shrink-0" />
    @unless ($mark)
        <span class="flex flex-col">
            <span class="text-[1.35rem] leading-none font-semibold tracking-[-0.02em] {{ $dark ? 'text-white' : 'text-navy' }}">AivraSol</span>
            @if ($tagline)
                <span class="mt-1 text-[11px] leading-none {{ $dark ? 'text-white/60' : 'text-muted' }}">School Management System</span>
            @endif
        </span>
    @endunless
</span>
