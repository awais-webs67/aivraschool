@props(['homeUrl' => null])
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    @include('partials.head')
</head>
<body class="min-h-full">
    <div class="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
        <aside class="hidden bg-navy p-10 text-white lg:flex lg:flex-col lg:justify-between xl:p-14">
            <a href="{{ $homeUrl ?? '#' }}" class="self-start"><x-logo dark tagline /></a>
            <div class="max-w-md">
                {{ $aside }}
            </div>
            <p class="text-xs text-white/50">&copy; {{ date('Y') }} AivraSol. All rights reserved.</p>
        </aside>

        <main class="flex flex-col justify-center px-4 py-10 sm:px-8">
            <div class="mx-auto w-full max-w-sm">
                <div class="mb-8 lg:hidden"><x-logo tagline /></div>
                <div class="mb-6 space-y-3 empty:hidden"><x-flash /></div>
                {{ $slot }}
            </div>
        </main>
    </div>
</body>
</html>
