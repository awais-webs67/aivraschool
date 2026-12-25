<x-layouts.school heading="Notifications" subheading="Messages, diary, results, fees and announcements meant for you.">
    @if ($notifications->contains(fn ($n) => ! $n->read_at))
        <x-slot:actions>
            <form method="POST" action="{{ route('school.notifications.read') }}">@csrf<button class="btn btn-secondary"><x-icon name="check" size="4" /> Mark all read</button></form>
        </x-slot:actions>
    @endif

    <div class="card max-w-3xl">
        <ul class="divide-y divide-line">
            @forelse ($notifications as $n)
                <li><a href="{{ route('school.notifications.open', $n) }}" class="flex gap-3 px-5 py-3.5 hover:bg-canvas">
                    <span class="mt-0.5 grid size-9 shrink-0 place-items-center rounded-full {{ $n->read_at ? 'bg-chip text-muted' : 'bg-brand-tint text-brand-text' }}"><x-icon :name="\App\Models\UserNotification::ICONS[$n->kind] ?? 'bell'" size="4" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm {{ $n->read_at ? 'text-body' : 'font-semibold text-ink' }}">{{ $n->title }}</span>
                        @if ($n->body)<span class="mt-0.5 block text-sm text-muted">{{ $n->body }}</span>@endif
                    </span>
                    <span class="shrink-0 text-xs text-muted" title="{{ $n->created_at->format('d M Y, g:i a') }}">{{ $n->created_at->diffForHumans(short: true) }}</span>
                </a></li>
            @empty
                <li class="px-5 py-14 text-center text-sm text-muted">No notifications yet.</li>
            @endforelse
        </ul>
    </div>
    <div class="mt-4 max-w-3xl">{{ $notifications->links() }}</div>
</x-layouts.school>
