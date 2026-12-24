<x-layouts.school heading="School setup" subheading="Choose what your school uses. Turned-off parts disappear from everyone's menu; their records are kept.">
    @include('school.setup._nav')

    <form method="POST" action="{{ route('school.setup.features.update') }}" class="space-y-6">
        @csrf @method('PUT')

        <section class="card">
            <div class="card-header"><div><h2 class="card-title">Always on</h2><p class="mt-0.5 text-sm text-muted">The everyday work of every school.</p></div></div>
            <ul class="grid gap-px bg-line sm:grid-cols-2">
                @foreach (\App\Http\Controllers\School\Setup\FeatureController::CORE as [$name, $hint, $module])
                    <li class="flex items-start gap-3 bg-white px-5 py-3.5 {{ $loop->last && $loop->count % 2 ? 'sm:col-span-2' : '' }}">
                        <x-icon :name="$inPlan($module) ? 'check-circle' : 'lock'" size="5" class="mt-0.5 shrink-0 {{ $inPlan($module) ? 'text-success' : 'text-muted' }}" />
                        <span><span class="block text-sm font-semibold text-ink">{{ $name }}</span><span class="block text-sm text-muted">{{ $inPlan($module) ? $hint : 'Not in your plan. Ask AivraSol to upgrade.' }}</span></span>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="card">
            <div class="card-header"><div><h2 class="card-title">Optional</h2><p class="mt-0.5 text-sm text-muted">Turn on only what your school needs.</p></div></div>
            <ul class="divide-y divide-line">
                @foreach (\App\Support\SchoolFeatures::OPTIONAL as $key => [$name, $hint])
                    @php $available = $inPlan($planModule[$key] ?? null) && ($key !== 'ai' || $school->aiMonthlyLimit() > 0); @endphp
                    <li>
                        <label class="flex items-center gap-4 px-5 py-4 {{ $available ? 'cursor-pointer hover:bg-canvas' : 'opacity-60' }}">
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold text-ink">{{ $name }}</span>
                                <span class="block text-sm text-muted">{{ $available ? $hint : 'Not in your plan. Ask AivraSol to upgrade.' }}</span>
                            </span>
                            <input type="checkbox" name="features[]" value="{{ $key }}" class="switch" @checked(in_array($key, $enabled, true)) @disabled(! $available)>
                        </label>
                    </li>
                @endforeach
            </ul>
        </section>

        <div class="flex justify-end"><button class="btn btn-primary">Save features</button></div>
    </form>
</x-layouts.school>
