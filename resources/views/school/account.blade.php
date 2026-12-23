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
                <x-form.input name="password" type="password" data-rules="{{ \App\Support\PasswordRules::SCHOOL }}" label="New password" required autocomplete="new-password" hint="At least 8 characters with letters and numbers." />
                <x-form.input name="password_confirmation" type="password" data-match="password" label="New password again" required autocomplete="new-password" />
                <button class="btn btn-primary">Change password</button>
            </div>
        </form>
    </div>

    @unless ($user->isParent())
        <section class="card mt-6 max-w-4xl">
            <div class="card-header">
                <div><h2 class="card-title">Two-step sign-in</h2><p class="mt-0.5 text-sm text-muted">After your password, sign-in also asks for a code from an authenticator app on your phone.</p></div>
                @if ($user->hasTwoFactor())<span class="badge badge-success">On</span>@else<span class="badge badge-neutral">Off</span>@endif
            </div>
            <div class="card-body">
                @if ($user->hasTwoFactor())
                    @if (session('show_codes'))
                        <div class="mb-5 rounded-lg border border-line bg-canvas p-4">
                            <p class="text-sm font-semibold text-ink">Recovery codes</p>
                            <p class="mt-1 text-sm text-muted">Each works once if you lose your phone. Write them down now; they are not shown again.</p>
                            <ul class="mt-3 grid grid-cols-2 gap-2 font-mono text-sm sm:grid-cols-4">@foreach ($user->two_factor_recovery_codes ?? [] as $c)<li>{{ $c }}</li>@endforeach</ul>
                        </div>
                    @endif
                    <form method="POST" action="{{ route('school.account.two-factor.disable') }}" class="flex flex-wrap items-end gap-3" data-confirm="Turn off two-step sign-in?">
                        @csrf @method('DELETE')
                        <x-form.input name="password" id="tf-off-password" type="password" label="Your password" required autocomplete="current-password" />
                        <button class="btn btn-danger-outline">Turn off</button>
                    </form>
                @elseif ($pendingSecret)
                    <div class="grid gap-6 sm:grid-cols-[12rem_1fr]">
                        <div class="grid size-48 place-items-center rounded-lg border border-line bg-white p-2" data-qr="{{ \App\Support\Totp::uri($pendingSecret, $user->email ?? $user->phone ?? $user->name) }}" aria-label="QR code for your authenticator app"></div>
                        <div>
                            <p class="text-sm text-body">Scan the code with Google Authenticator, Microsoft Authenticator or a similar app. Or type this key:</p>
                            <p class="mt-2 font-mono text-sm break-all text-ink">{{ $pendingSecret }}</p>
                            <form method="POST" action="{{ route('school.account.two-factor.confirm') }}" class="mt-5 flex flex-wrap items-end gap-3">
                                @csrf
                                <x-form.input name="code" label="6-digit code" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" />
                                <button class="btn btn-primary">Turn on</button>
                            </form>
                        </div>
                    </div>
                @else
                    <form method="POST" action="{{ route('school.account.two-factor.enable') }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        <x-form.input name="password" id="tf-on-password" type="password" label="Your password" required autocomplete="current-password" />
                        <button class="btn btn-primary"><x-icon name="shield" size="4" /> Set up two-step sign-in</button>
                    </form>
                    @if ($user->isPrincipal() || $user->role === 'admin')<p class="mt-3 text-sm text-muted">Recommended for you: your login can see fees and student records.</p>@endif
                @endif
            </div>
        </section>
    @endunless
</x-layouts.school>
