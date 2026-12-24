<x-layouts.school heading="Admins & access" subheading="Give each school admin only the modules they work in.">
    <x-slot:actions>
        <a href="{{ route('school.access.create') }}" class="btn btn-primary"><x-icon name="plus" size="4" /> Add school admin</a>
    </x-slot:actions>

    <section class="card">
        <div class="card-header"><h2 class="card-title">School admins</h2><span class="text-sm text-muted">{{ $admins->count() }}</span></div>
        @if ($admins->isEmpty())
            <div class="px-5 py-10 text-center">
                <p class="font-semibold text-ink">No school admins yet</p>
                <p class="mx-auto mt-1 max-w-md text-sm text-muted">Add an admin for each office job, for example one for admissions and one for fees, and tick the modules they need.</p>
            </div>
        @else
            <ul class="divide-y divide-line">
                @foreach ($admins as $admin)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4">
                        <div class="min-w-[12rem] flex-1">
                            <p class="font-semibold text-ink">{{ $admin->name }} @unless ($admin->is_active)<span class="badge badge-neutral ml-1">Switched off</span>@endunless</p>
                            <p class="text-sm font-medium text-brand-text">{{ $admin->roleLabel() }}</p>
                            <p class="text-sm text-muted">{{ $admin->email }}{{ $admin->last_login_at ? ', last signed in '.$admin->last_login_at->diffForHumans() : ', has not signed in yet' }}</p>
                        </div>
                        <div class="flex min-w-0 flex-[2] flex-wrap gap-1">
                            @forelse ($admin->permissionLabels() as $label)
                                <span class="badge badge-brand">{{ $label }}</span>
                            @empty
                                <span class="text-sm text-muted">Dashboard and notices only</span>
                            @endforelse
                        </div>
                        <a href="{{ route('school.access.edit', $admin) }}" class="btn btn-secondary btn-sm">Change access</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="card">
            <div class="card-header"><h2 class="card-title">Principal</h2></div>
            <ul class="divide-y divide-line">
                @foreach ($principals as $p)
                    <li class="px-5 py-3"><p class="font-medium text-ink">{{ $p->name }}</p><p class="text-sm text-muted">{{ $p->email }}. Every module in your plan, school settings and access.</p></li>
                @endforeach
            </ul>
        </section>
        <section class="card">
            <div class="card-header">
                <h2 class="card-title">Teachers</h2>
                <a href="{{ route('school.staff.index') }}" class="text-sm font-semibold text-brand-text hover:underline">Manage in Staff</a>
            </div>
            <p class="px-5 pt-4 text-sm text-muted">Teachers work with their own classes: attendance, diary, marks and their parents. Give a teacher a login from their staff record.</p>
            <ul class="divide-y divide-line">
                @forelse ($teachers->take(8) as $t)
                    <li class="flex items-center justify-between gap-3 px-5 py-3 text-sm"><span class="truncate font-medium text-ink">{{ $t->name }}</span>@unless ($t->is_active)<span class="badge badge-neutral">Switched off</span>@endunless</li>
                @empty
                    <li class="px-5 py-4 text-sm text-muted">No teacher logins yet.</li>
                @endforelse
            </ul>
            @if ($teachers->count() > 8)<p class="border-t border-line px-5 py-3 text-sm text-muted">and {{ $teachers->count() - 8 }} more</p>@endif
        </section>
    </div>
</x-layouts.school>
