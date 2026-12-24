{{-- School setup is one menu item; its parts are tabs. --}}
<nav class="tabs mb-6" aria-label="School setup">
    @foreach ([
        'school.setup.profile' => 'School profile',
        'school.setup.classes' => 'Classes & sections',
        'school.setup.subjects' => 'Subjects',
        'school.setup.sessions' => 'Sessions',
        'school.setup.features' => 'Features',
    ] as $route => $label)
        <a href="{{ route($route) }}" class="tab" @if (request()->routeIs($route.'*')) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
