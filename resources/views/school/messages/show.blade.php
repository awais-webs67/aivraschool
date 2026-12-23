@php $me = auth('school')->user(); @endphp
<x-layouts.school :heading="$conversation->student->name" :subheading="$conversation->student->classLabel().', with '.($me->isTeacher() ? ($parents->pluck('name')->join(', ') ?: 'parents') : $conversation->teacher->name)">
    <x-slot:actions>
        <a href="{{ route('school.messages.index') }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> Messages</a>
    </x-slot:actions>

    <section class="card max-w-3xl">
        <ul id="thread" class="space-y-3 bg-canvas px-4 py-5 sm:px-5" data-poll="{{ route('school.messages.poll', $conversation) }}" data-after="{{ $messages->last()?->id ?? 0 }}" aria-live="polite">
            @foreach ($messages as $m)
                @include('school.messages._message', ['m' => $m, 'me' => $me])
            @endforeach
        </ul>
        @if ($canReply)
            <form id="latest" method="POST" action="{{ route('school.messages.reply', $conversation) }}" class="flex items-end gap-2 border-t border-line p-4">
                @csrf
                <label for="body" class="sr-only">Reply</label>
                <textarea id="body" name="body" rows="2" maxlength="2000" required class="input min-h-11 flex-1 resize-y" placeholder="Write a reply"></textarea>
                <button class="btn btn-primary"><x-icon name="send" size="4" /> Send</button>
            </form>
            @error('body')<p class="error px-4 pb-3">{{ $message }}</p>@enderror
        @else
            <p class="border-t border-line px-5 py-3 text-sm text-muted">You can read this conversation. Only the teacher and parents write in it.</p>
        @endif
    </section>
</x-layouts.school>
