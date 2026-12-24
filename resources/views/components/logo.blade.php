@props(['dark' => false, 'tagline' => false, 'mark' => false])
{{-- AivraSol logo: the icon and the "aivrasol" wordmark, with "School Management System" under it when tagline is set --}}
<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center gap-2.5']) }}>
    <x-logo-mark :dark="$dark" class="size-9 shrink-0" />
    @unless ($mark)
        <span class="flex flex-col">
            <x-logo-wordmark class="h-[1.15rem] w-auto {{ $dark ? 'text-white' : 'text-navy' }}" />
            @if ($tagline)
                <span class="mt-1.5 text-[11px] leading-none {{ $dark ? 'text-white/60' : 'text-muted' }}">School Management System</span>
            @endif
        </span>
    @endunless
</span>
