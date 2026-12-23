@php $me = auth('school')->user(); @endphp
<x-layouts.school heading="Messages" :subheading="$me->isParent() ? 'Write to your children\'s teachers.' : ($me->isPrincipal() ? 'Conversations between parents and teachers.' : 'Conversations with the parents of your students.')">
    @if ($canStart)
        <x-slot:actions>
            <a href="{{ route('school.messages.create') }}" class="btn btn-primary"><x-icon name="plus" size="4" /> New message</a>
        </x-slot:actions>
    @endif

    <section class="card">
        @if ($conversations->isEmpty())
            <div class="px-5 py-14 text-center">
                <p class="font-semibold text-ink">No messages yet</p>
                <p class="mx-auto mt-1 max-w-md text-sm text-muted">{{ $me->isParent() ? 'Ask a teacher about homework, a test or anything about your child.' : ($canStart ? 'Write to a parent about their child: progress, behaviour or a reminder.' : 'Parents and teachers have not written to each other yet.') }}</p>
            </div>
        @else
            <ul class="divide-y divide-line">
                @foreach ($conversations as $c)
                    @php $n = $unread[$c->id] ?? 0; @endphp
                    <li>
                        <a href="{{ route('school.messages.show', $c) }}" class="flex items-center gap-4 px-5 py-3.5 hover:bg-canvas">
                            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-brand-tint text-sm font-semibold text-brand-text">{{ $c->student->initials() }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm {{ $n ? 'font-semibold text-ink' : 'font-medium text-ink' }}">
                                    {{ $c->student->name }}, {{ $c->student->classLabel() }}
                                    <span class="font-normal text-muted">with {{ $me->isTeacher() ? 'parents' : $c->teacher->name }}</span>
                                </span>
                                <span class="block truncate text-sm {{ $n ? 'text-ink' : 'text-muted' }}">{{ $c->latestMessage?->sender_id === $me->id ? 'You: ' : '' }}{{ $c->latestMessage?->body }}</span>
                            </span>
                            <span class="shrink-0 text-right">
                                <span class="block text-xs text-muted">{{ $c->last_message_at?->isToday() ? $c->last_message_at->format('g:i a') : $c->last_message_at?->format('j M') }}</span>
                                @if ($n)<span class="mt-1 inline-block rounded bg-brand px-1.5 text-[11px] leading-5 font-semibold text-white">{{ $n }} new</span>@endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($conversations->hasPages())<div class="border-t border-line px-4 py-3">{{ $conversations->links() }}</div>@endif
        @endif
    </section>
</x-layouts.school>
