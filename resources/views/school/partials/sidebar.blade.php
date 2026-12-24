{{-- School portal sidebar: the school first, then the work areas this person can open (SchoolMenu) --}}
<div class="flex h-full flex-col">
    <a href="{{ route('school.dashboard') }}" class="flex items-center gap-3 pt-5 pr-12 pb-4 pl-5 lg:pr-5" title="{{ $school->name }}">
        <x-school-badge :school="$school" />
        <span class="min-w-0">
            <span class="line-clamp-2 text-sm leading-snug font-semibold text-white">{{ $school->name }}</span>
            @if ($session = \App\Models\AcademicSession::current())<span class="mt-0.5 block text-xs text-white/55">Session {{ $session->name }}</span>@endif
        </span>
    </a>
    <nav class="flex-1 overflow-y-auto px-3 pb-4" aria-label="Main">
        @foreach (\App\Support\SchoolMenu::for($user, $school) as $section => $items)
            @if ($section !== '')<p class="nav-section">{{ $section }}</p>@endif
            <div class="space-y-0.5">
                @foreach ($items as $item)
                    <a href="{{ route($item['route']) }}" class="nav-link" @if (request()->routeIs($item['active'])) aria-current="page" @endif>
                        <x-icon :name="$item['icon']" size="4" /> <span class="truncate">{{ $item['label'] }}</span>
                        @if ($item['count'])<span class="ml-auto rounded bg-brand px-1.5 text-[11px] leading-5 font-semibold text-white" aria-label="{{ $item['count'] }} waiting">{{ $item['count'] }}</span>@endif
                    </a>
                @endforeach
            </div>
        @endforeach
    </nav>
    <div class="flex items-center gap-2 border-t border-white/10 px-5 py-3 text-xs text-white/55">
        <x-logo-mark dark class="size-5" /> AivraSol School Management
    </div>
</div>
