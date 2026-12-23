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

        <section class="card">
            <div class="card-header"><div><h2 class="card-title">Modules</h2><p class="mt-0.5 text-sm text-muted">Tick what this admin works on. Changes apply on their next page.</p></div></div>
            @error('permissions.*')<p class="error px-5 pt-4">{{ $message }}</p>@enderror
            <div class="grid gap-px bg-line sm:grid-cols-2">
                @foreach ($modules as $key => $m)
                    <label class="flex items-start gap-3 bg-white px-5 py-4 {{ $m['available'] ? 'cursor-pointer hover:bg-canvas' : 'opacity-60' }}">
                        <input type="checkbox" name="permissions[]" value="{{ $key }}" class="checkbox mt-0.5" @checked(in_array($key, $chosen, true)) @disabled(! $m['available'])>
                        <span>
                            <span class="block text-sm font-semibold text-ink">{{ $m['label'] }}</span>
                            <span class="block text-sm text-muted">{{ $m['available'] ? $m['hint'] : 'Not in your plan. Ask AivraSol to upgrade.' }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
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
