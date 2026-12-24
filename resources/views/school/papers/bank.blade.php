<x-layouts.school heading="Question bank" subheading="Questions saved from papers, ready to add to new papers. {{ number_format($total) }} in all.">
    <x-slot:actions><a href="{{ route('school.papers.index') }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> Question papers</a></x-slot:actions>

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-3 px-5 py-4" data-no-live-check>
        <x-form.input name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Words in the question" class="min-w-48 flex-1" />
        <x-form.select name="subject_id" label="Subject" placeholder="All" :value="$filters['subject_id'] ?? ''" :options="$subjects->pluck('name', 'id')->all()" />
        <x-form.select name="class_id" label="Class" placeholder="All" :value="$filters['class_id'] ?? ''" :options="$classes->pluck('name', 'id')->all()" />
        <x-form.select name="type" label="Type" placeholder="All" :value="$filters['type'] ?? ''" :options="\App\Models\PaperQuestion::TYPES" />
        <x-form.select name="chapter" label="Chapter" placeholder="All" :value="$filters['chapter'] ?? ''" :options="$chapters->combine($chapters)->all()" />
        <button class="btn btn-secondary">Filter</button>
    </form>

    <div class="card">
        @if ($questions->isEmpty())
            <div class="px-5 py-14 text-center">
                <p class="font-semibold text-ink">No questions here yet</p>
                <p class="mx-auto mt-1 max-w-md text-sm text-muted">Open a paper, click a question and use <span class="font-medium">Save to the question bank</span>. Then add it to any later paper with <span class="font-medium">From the bank</span>.</p>
            </div>
        @else
            <ul class="divide-y divide-line">
                @foreach ($questions as $b)
                    <li class="flex gap-4 px-5 py-4">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm text-ink">{{ \App\Support\RichText::text($b->body, 300) }}</p>
                            <p class="mt-1.5 flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted">
                                <span class="badge badge-neutral">{{ \App\Models\PaperQuestion::TYPES[$b->type] ?? $b->type }}</span>
                                <span>{{ $b->subject?->name }}</span>@if ($b->schoolClass)<span>{{ $b->schoolClass->name }}</span>@endif
                                @if ($b->chapter)<span>{{ $b->chapter }}</span>@endif
                                <span>{{ rtrim(rtrim(number_format((float) $b->marks, 2), '0'), '.') }} marks</span>
                                <span>Used {{ $b->times_used }}×</span>
                                <span>By {{ $b->author?->name ?? '—' }}</span>
                            </p>
                        </div>
                        @if ($b->created_by === auth('school')->id() || auth('school')->user()->allows('papers.approve'))
                            <form method="POST" action="{{ route('school.papers.bank.destroy', $b) }}" data-confirm="Remove this question from the bank?">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm text-danger" aria-label="Remove"><x-icon name="trash" size="4" /></button></form>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($questions->hasPages())<div class="border-t border-line px-4 py-3">{{ $questions->links() }}</div>@endif
        @endif
    </div>
</x-layouts.school>
