{{-- Staff is one menu item: staff, class teachers and leave requests are its tabs. --}}
@php $u = auth('school')->user(); $waiting = $u->allows('approvals') ? \App\Http\Controllers\School\ApprovalController::waiting() : 0; @endphp
<nav class="tabs mb-6" aria-label="Staff">
    @if ($u->allows('staff.manage'))
        <a href="{{ route('school.staff.index') }}" class="tab" @if (request()->routeIs('school.staff.index', 'school.staff.show', 'school.staff.create', 'school.staff.edit')) aria-current="page" @endif>Staff</a>
        <a href="{{ route('school.staff.teaching') }}" class="tab" @if (request()->routeIs('school.staff.teaching*')) aria-current="page" @endif>Who teaches what</a>
        <a href="{{ route('school.staff.class-teachers') }}" class="tab" @if (request()->routeIs('school.staff.class-teachers*')) aria-current="page" @endif>Class teachers</a>
    @endif
    @if ($u->allows('approvals'))
        <a href="{{ route('school.approvals') }}" class="tab" @if (request()->routeIs('school.approvals')) aria-current="page" @endif>Leave requests @if ($waiting)<span class="nav-count ml-0">{{ $waiting }}</span>@endif</a>
    @endif
</nav>
