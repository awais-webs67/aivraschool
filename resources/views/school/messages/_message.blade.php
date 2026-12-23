@php $mine = $m->sender_id === $me->id; @endphp
<li class="flex {{ $mine ? 'justify-end' : 'justify-start' }}" data-message="{{ $m->id }}">
    <div class="max-w-[85%] rounded-lg px-4 py-2.5 sm:max-w-[70%] {{ $mine ? 'bg-brand text-white' : 'border border-line bg-white text-ink' }}">
        @unless ($mine)<p class="mb-0.5 text-xs font-semibold {{ $m->sender?->isTeacher() ? 'text-brand-text' : 'text-steel' }}">{{ $m->sender?->name ?? 'Former user' }}{{ $m->sender?->isTeacher() ? ', teacher' : '' }}</p>@endunless
        <p class="text-sm break-words whitespace-pre-line">{{ $m->body }}</p>
        <p class="mt-1 text-right text-[11px] {{ $mine ? 'text-white/75' : 'text-muted' }}">{{ $m->created_at->isToday() ? $m->created_at->format('g:i a') : $m->created_at->format('j M, g:i a') }}</p>
    </div>
</li>
