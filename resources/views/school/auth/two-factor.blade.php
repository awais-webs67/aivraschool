<x-layouts.auth>
    <x-slot:aside>
        <p class="eyebrow text-brand">School portal</p>
        <h2 class="font-display mt-3 text-4xl leading-tight xl:text-5xl">{{ $school->name }}</h2>
        <p class="mt-5 text-white/70">Two-step sign-in keeps student and fee records safe even if a password is stolen.</p>
    </x-slot:aside>

    <h1 class="font-display text-3xl">Enter your code</h1>
    <p class="mt-2 text-sm text-body">Open your authenticator app and enter the 6-digit code for {{ $school->name }}. Lost your phone? Enter one of your recovery codes.</p>

    <form method="POST" action="{{ route('school.two-factor.store') }}" class="mt-8 space-y-5">
        @csrf
        <x-form.input name="code" label="Code" required autofocus autocomplete="one-time-code" inputmode="numeric" maxlength="20" />
        <button class="btn btn-primary w-full">Sign in</button>
    </form>
    <p class="mt-6 text-center text-sm"><a href="{{ route('school.login') }}" class="font-medium text-brand-text hover:underline">Back to sign in</a></p>
</x-layouts.auth>
