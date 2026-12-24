{{-- School portal sidebar: the school first, then the work areas this person can open (SchoolMenu) --}}
<div class="flex h-full flex-col">
    <a href="{{ route('school.dashboard') }}" class="flex items-center gap-3 border-b border-white/[.08] pt-5 pr-12 pb-4 pl-5 lg:pr-5" title="{{ $school->name }}">
        <x-school-badge :school="$school" />
        <span class="min-w-0">
            <span class="line-clamp-2 text-sm leading-snug font-semibold text-white">{{ $school->name }}</span>
            @if ($session = \App\Models\AcademicSession::current())<span class="mt-0.5 block text-xs text-white/55">Session {{ $session->name }}</span>@endif
        </span>
    </a>
    <nav class="nav-scroll flex-1 overflow-y-auto px-3 pb-4" aria-label="Main">
        @foreach (\App\Support\SchoolMenu::for($user, $school) as $section => $items)
            @if ($section !== '')<p class="nav-section">{{ $section }}</p>@endif
            <div class="space-y-0.5">
                @foreach ($items as $item)
                    <a href="{{ route($item['route']) }}" class="nav-link" @if (request()->routeIs($item['active'])) aria-current="page" @endif>
                        <x-icon :name="$item['icon']" /> <span class="truncate">{{ $item['label'] }}</span>
                        @if ($item['count'])<span class="nav-count" aria-label="{{ $item['count'] }} waiting">{{ $item['count'] }}</span>@endif
                    </a>
                @endforeach
            </div>
        @endforeach
    </nav>
    <div class="flex shrink-0 items-center gap-2 border-t border-white/[.08] px-5 py-3.5 text-[11px] text-white/45">
        <x-logo-wordmark class="h-3.5 w-auto text-white/70" /> <span>by AivraSol</span>
    </div>
</div>
