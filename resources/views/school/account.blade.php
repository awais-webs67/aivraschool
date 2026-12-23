<x-layouts.school heading="My account" :subheading="$user->roleLabel().' at '.current_school()->name">
    <div class="grid max-w-4xl gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ route('school.account.update') }}" class="card">
            @csrf @method('PUT')
            <div class="card-header"><h2 class="card-title">Your details</h2></div>
            <div class="card-body space-y-4">
                <x-form.input name="name" label="Name" :value="$user->name" required maxlength="120" />
                <x-form.input name="phone" type="tel" label="Phone" :value="$user->phone" maxlength="30" :hint="$user->isParent() ? 'You sign in with this number.' : 'Can also be used to sign in.'" />
                @if ($user->email)<p class="text-sm text-body">Signs in with <strong>{{ $user->email }}</strong>. Ask {{ $user->isPrincipal() ? 'AivraSol' : 'your principal' }} to change it.</p>@endif
                <button class="btn btn-primary">Save details</button>
            </div>
        </form>

        <form method="POST" action="{{ route('school.account.password') }}" class="card">
            @csrf @method('PUT')
            <div class="card-header"><h2 class="card-title">Change password</h2></div>
            <div class="card-body space-y-4">
                <x-form.input name="current_password" type="password" label="Current password" required autocomplete="current-password" />
                <x-form.input name="password" type="password" label="New password" required autocomplete="new-password" hint="At least 8 characters with letters and numbers." />
                <x-form.input name="password_confirmation" type="password" label="New password again" required autocomplete="new-password" />
                <button class="btn btn-primary">Change password</button>
            </div>
        </form>
    </div>
</x-layouts.school>
