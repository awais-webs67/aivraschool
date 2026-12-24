@php $editing = $admin->exists; $chosen = old('permissions', $admin->permissions ?? []); @endphp
<x-layouts.school :heading="$editing ? 'Access for '.$admin->name : 'Add school admin'" subheading="They see only the modules you tick, nothing else.">
    <x-slot:actions>
        <a href="{{ route('school.access.index') }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> Admins & access</a>
    </x-slot:actions>

    <form method="POST" action="{{ $editing ? route('school.access.update', $admin) : route('school.access.store') }}" class="max-w-4xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="card">
            <div class="card-header"><h2 class="card-title">Login</h2></div>
            <div class="card-body grid gap-5 sm:grid-cols-2">
                <x-form.input name="name" label="Full name" :value="$admin->name" required maxlength="120" />
                <x-form.input name="email" type="email" label="Email (used to sign in)" :value="$admin->email" required maxlength="150" autocomplete="off" />
                <x-form.input name="phone" type="tel" label="Phone (optional)" :value="$admin->phone" maxlength="30" hint="Can also be used to sign in." />
                <x-form.input name="password" type="password" data-rules="{{ \App\Support\PasswordRules::SCHOOL }}" :label="$editing ? 'New password' : 'Password'" :required="! $editing" autocomplete="new-password"
                    :hint="$editing ? 'Leave blank to keep the current password.' : 'At least 8 characters with letters and numbers. Share it with them privately.'" />
            </div>
        </section>

        <section class="card" data-admin-roles>
            <div class="card-header"><div><h2 class="card-title">Job</h2><p class="mt-0.5 text-sm text-muted">Pick a ready job to tick its modules, or tick modules yourself below.</p></div></div>
            <div class="card-body space-y-5">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (\App\Models\User::ADMIN_ROLES as $key => [$title, $hint, $mods])
                        <button type="button" class="role-card" data-admin-role="{{ $title }}" data-modules='@json($mods)' aria-pressed="false">
                            <span class="block text-sm font-semibold text-ink">{{ $title }}</span>
                            <span class="mt-0.5 block text-xs text-muted">{{ $hint }}</span>
                        </button>
                    @endforeach
                </div>
                <x-form.input name="job_title" label="Job title" :value="$admin->job_title" maxlength="60" placeholder="e.g. Fee manager" hint="Shown beside their name across the portal." data-job-title />
            </div>
        </section>

        <section class="card">
            <div class="card-header"><div><h2 class="card-title">Modules</h2><p class="mt-0.5 text-sm text-muted">What this admin can open. Changes apply on their next page.</p></div></div>
            @error('permissions.*')<p class="error px-5 pt-4">{{ $message }}</p>@enderror
            @php $givable = collect($modules)->filter(fn ($m) => $m['available']); $off = collect($modules)->reject(fn ($m) => $m['available']); @endphp
            <div class="grid gap-px bg-line sm:grid-cols-2">
                @foreach ($givable as $key => $m)
                    <label class="flex cursor-pointer items-start gap-3 bg-white px-5 py-4 hover:bg-canvas {{ $loop->last && $loop->count % 2 ? 'sm:col-span-2' : '' }}">
                        <input type="checkbox" name="permissions[]" value="{{ $key }}" class="checkbox mt-0.5" data-module @checked(in_array($key, $chosen, true))>
                        <span>
                            <span class="block text-sm font-semibold text-ink">{{ $m['label'] }}</span>
                            <span class="block text-sm text-muted">{{ $m['hint'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @if ($off->isNotEmpty())
                <p class="border-t border-line px-5 py-3 text-sm text-muted">Not available: {{ $off->pluck('label')->join(', ', ' and ') }}. Turn them on in <a href="{{ route('school.setup.features') }}" class="font-semibold text-brand-text hover:underline">School setup → Features</a> (or your plan).</p>
            @endif
        </section>

        @if ($editing)
            <section class="card">
                <label class="card-body flex items-start gap-3">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="checkbox mt-0.5" @checked(old('is_active', $admin->is_active))>
                    <span><span class="block text-sm font-semibold text-ink">Can sign in</span><span class="block text-sm text-muted">Untick to stop their access straight away. Their name stays on records they made.</span></span>
                </label>
            </section>
        @endif

        <div class="flex justify-end gap-2">
            <a href="{{ route('school.access.index') }}" class="btn btn-ghost">Cancel</a>
            <button class="btn btn-primary">{{ $editing ? 'Save access' : 'Add school admin' }}</button>
        </div>
    </form>
</x-layouts.school>
