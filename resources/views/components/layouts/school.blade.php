@props(['title' => null, 'heading' => null, 'subheading' => null, 'assets' => []])
@php
    $school = current_school();
    $user = auth('school')->user();
    // Built once, shown in the desktop sidebar and the phone drawer (it runs a few queries).
    $sidebar = view('school.partials.sidebar', ['school' => $school, 'user' => $user])->render();
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    @include('partials.head', ['title' => ($title ?? $heading).' – '.$school->name])
    @if ($assets)@vite($assets)@endif
</head>
<body class="min-h-full">
    <aside class="fixed inset-y-0 left-0 z-30 hidden w-64 bg-navy lg:block">
        {!! $sidebar !!}
    </aside>

    <div id="mobile-nav" class="drawer drawer-left lg:hidden" role="dialog" aria-modal="true" aria-label="Menu">
        <div class="drawer-backdrop" data-drawer-close></div>
        <aside class="drawer-panel w-72 bg-navy">
            <button type="button" class="drawer-close absolute top-3 right-3 z-10 text-white/70 hover:bg-white/10 hover:text-white" data-drawer-close aria-label="Close menu"><x-icon name="x" /></button>
            {!! $sidebar !!}
        </aside>
    </div>

    <div class="lg:pl-64">
        <header class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-line bg-white px-4 sm:px-6">
            <button type="button" class="hamburger -ml-2 shrink-0 lg:hidden" data-drawer-open="#mobile-nav" aria-controls="mobile-nav" aria-expanded="false" aria-label="Menu">
                <span></span><span></span><span></span>
            </button>
            <p class="truncate font-semibold text-ink lg:hidden">{{ $school->name }}</p>
            @php
                $unread = \App\Http\Controllers\School\NotificationController::unread($user->id);
                $latest = \App\Models\UserNotification::query()->where('user_id', $user->id)->latest('id')->limit(8)->get();
            @endphp
            <div class="relative ml-auto">
                <button type="button" class="relative grid size-9 place-items-center rounded-md text-body transition-colors hover:bg-chip" data-menu="#bell-menu" aria-haspopup="true" aria-expanded="false" aria-label="Notifications{{ $unread ? ', '.$unread.' new' : '' }}" data-bell data-bell-url="{{ route('school.notifications.count') }}">
                    <x-icon name="bell" size="5" />
                    <span class="absolute -top-0.5 -right-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-brand px-1 text-[10px] leading-none font-bold text-white" data-bell-count @if (! $unread) hidden @endif>{{ $unread > 99 ? '99+' : $unread }}</span>
                </button>
                <div id="bell-menu" class="menu right-0 w-[22rem] p-0 max-sm:fixed max-sm:inset-x-2 max-sm:top-14 max-sm:w-auto" role="menu" hidden>
                    <div class="flex items-center justify-between border-b border-line px-4 py-2.5">
                        <p class="text-sm font-semibold text-ink">Notifications</p>
                        @if ($unread)
                            <form method="POST" action="{{ route('school.notifications.read') }}">@csrf<button class="text-xs font-semibold text-brand-text hover:underline">Mark all read</button></form>
                        @endif
                    </div>
                    <ul class="max-h-96 divide-y divide-line overflow-y-auto">
                        @forelse ($latest as $n)
                            <li><a href="{{ route('school.notifications.open', $n) }}" role="menuitem" class="flex gap-3 px-4 py-3 hover:bg-canvas {{ $n->read_at ? '' : 'bg-brand-tint/50' }}">
                                <span class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-full {{ $n->read_at ? 'bg-chip text-muted' : 'bg-brand-tint text-brand-text' }}"><x-icon :name="\App\Models\UserNotification::ICONS[$n->kind] ?? 'bell'" size="4" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm {{ $n->read_at ? 'text-body' : 'font-semibold text-ink' }}">{{ $n->title }}</span>
                                    @if ($n->body)<span class="mt-0.5 block truncate text-xs text-muted">{{ $n->body }}</span>@endif
                                    <span class="mt-0.5 block text-[11px] text-muted">{{ $n->created_at->diffForHumans() }}</span>
                                </span>
                            </a></li>
                        @empty
                            <li class="px-4 py-8 text-center text-sm text-muted">Nothing new. Messages, diary, results and fees will show here.</li>
                        @endforelse
                    </ul>
                    <a href="{{ route('school.notifications.index') }}" class="block border-t border-line px-4 py-2.5 text-center text-sm font-semibold text-brand-text hover:bg-canvas">See all</a>
                </div>
            </div>
            <div class="relative">
                <button type="button" class="flex items-center gap-2.5 rounded-md py-1 pr-1.5 pl-1 transition-colors hover:bg-chip" data-menu="#account-menu" aria-haspopup="true" aria-expanded="false">
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-navy text-sm font-semibold text-white">{{ strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                    <span class="hidden text-left sm:block">
                        <span class="block max-w-44 truncate text-sm leading-tight font-medium text-ink">{{ $user->name }}</span>
                        <span class="block text-xs leading-tight text-muted">{{ $user->roleLabel() }}</span>
                    </span>
                    <x-icon name="chevron-down" size="4" class="text-muted" />
                </button>
                <div id="account-menu" class="menu right-0 w-56" role="menu" hidden>
                    <p class="truncate px-3 pt-1.5 pb-2 text-xs text-muted sm:hidden">{{ $user->name }}, {{ $user->roleLabel() }}</p>
                    @foreach (\App\Support\SchoolMenu::account($user) as $item)
                        <a href="{{ route($item['route']) }}" class="menu-item justify-start" role="menuitem"><x-icon :name="$item['icon']" size="4" class="text-muted" /> {{ $item['label'] }}</a>
                    @endforeach
                    <form method="POST" action="{{ route('school.logout') }}" class="mt-1 border-t border-line pt-1">
                        @csrf
                        <button class="menu-item justify-start" role="menuitem"><x-icon name="logout" size="4" class="text-muted" /> Sign out</button>
                    </form>
                </div>
            </div>
        </header>

        @if ($impersonator = session('impersonator'))
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 bg-ink px-4 py-2.5 text-sm text-white sm:px-6">
                <span class="flex min-w-0 items-center gap-2"><x-icon name="eye" size="4" class="shrink-0 text-brand" /><span class="min-w-0">{{ $impersonator['name'] }} (AivraSol) is viewing this portal as <span class="font-semibold">{{ $user->name }}</span>.</span></span>
                <form method="POST" action="{{ route('school.impersonation.leave') }}" class="ml-auto">
                    @csrf
                    <button class="btn btn-sm btn-white"><x-icon name="arrow-left" size="4" /> Return to Super Admin</button>
                </form>
            </div>
        @endif

        @if ($school->inGracePeriod() || ($school->status->value === 'trial' && ($days = $school->daysLeft()) !== null && $days <= 5))
            <div class="border-b border-warning/20 bg-warning-tint px-4 py-2.5 text-sm text-warning sm:px-6">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1"><x-icon name="clock" size="4" class="shrink-0" />
                    <span class="min-w-0">
                        @if ($school->inGracePeriod())
                            Your subscription has ended. Please renew within {{ config('skooline.grace_days') }} days of the end date to avoid interruption.
                        @else
                            Your free trial ends {{ $days === 0 ? 'today' : 'in '.$days.' '.\Illuminate\Support\Str::plural('day', $days) }}.
                        @endif
                    </span>
                    @if ($user->isPrincipal())<a href="{{ route('school.renew') }}" class="font-semibold underline underline-offset-2">Renew now</a>@endif
                </div>
            </div>
        @endif

        <main class="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            @if ($heading)
                <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
                    <div class="min-w-0">
                        <h1 class="page-title">{{ $heading }}</h1>
                        @if ($subheading)<p class="mt-1.5 text-sm text-body">{{ $subheading }}</p>@endif
                    </div>
                    @isset($actions)
                        <div class="page-actions">{{ $actions }}</div>
                    @endisset
                </div>
            @endif
            <div class="mb-6 space-y-3 empty:hidden"><x-flash /></div>
            {{ $slot }}
        </main>
    </div>
</body>
</html>
