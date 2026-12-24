<x-layouts.auth :home-url="route('home')">
    <x-slot:aside>
        <h2 class="text-4xl leading-tight font-semibold tracking-tight">AivraSol Super Admin</h2>
        <p class="mt-5 text-white/75">Schools, plans, billing, support and backups for the whole platform.</p>
        <ul class="mt-8 space-y-3 text-sm text-white/80">
            @foreach (['Each school\'s data kept fully separate', 'Monthly, yearly, lifetime & per-student plans', 'Suspend, renew or upgrade a school in a few clicks'] as $point)
                <li class="flex items-center gap-3"><x-icon name="check" size="4" class="shrink-0 text-brand-soft" />{{ $point }}</li>
            @endforeach
        </ul>
    </x-slot:aside>

    <h1 class="font-display text-3xl">Super Admin</h1>
    <p class="mt-2 text-sm text-body">Sign in to the AivraSol platform panel.</p>

    <form method="POST" action="{{ route('admin.login.store') }}" class="mt-8 space-y-5">
        @csrf
        <x-form.input name="email" type="email" label="Email address" required autofocus autocomplete="username" />
        <x-form.input name="password" type="password" label="Password" required autocomplete="current-password" />
        <div class="flex items-center justify-between gap-3">
            <label class="flex items-center gap-2 text-sm text-body">
                <input type="checkbox" name="remember" class="checkbox"> Keep me signed in
            </label>
            <a href="{{ route('admin.password.request') }}" class="text-sm font-medium text-brand-text hover:underline">Forgot password?</a>
        </div>
        <button class="btn btn-primary w-full">Sign in</button>
    </form>

    <p class="mt-8 flex items-center gap-2 text-xs text-muted"><x-icon name="lock" size="4" /> Restricted area. All access is logged.</p>
</x-layouts.auth>
