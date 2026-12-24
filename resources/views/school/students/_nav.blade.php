{{-- Students is one menu item; families are a tab of it. --}}
@php $u = auth('school')->user(); @endphp
@if ($u->allows('families'))
    <nav class="tabs mb-6" aria-label="Students">
        <a href="{{ route('school.students.index') }}" class="tab" @if (request()->routeIs('school.students.*')) aria-current="page" @endif>Students</a>
        <a href="{{ route('school.families.index') }}" class="tab" @if (request()->routeIs('school.families.*')) aria-current="page" @endif>Families</a>
    </nav>
@endif
