@php
    $layout = $paper->layout();
    $w = $paper->printWords();
    $time = $paper->durationLabel();
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
@endphp
<!DOCTYPE html>
<html lang="{{ $paper->isUrdu() ? 'ur' : 'en' }}" dir="{{ $paper->isUrdu() ? 'rtl' : 'ltr' }}">
<head>
    @include('partials.head', ['title' => 'Answer key: '.$paper->title, 'index' => false])
    @vite(['resources/css/paper.css', 'resources/js/paper-print.js'])
</head>
<body class="bg-canvas p-4">
    <div class="no-print mx-auto mb-4 flex max-w-[210mm] flex-wrap items-center justify-between gap-2" dir="ltr">
        <a href="{{ route('school.papers.edit', $paper) }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> Back to the paper</a>
        <div class="flex gap-2">
            <a href="{{ route('school.papers.print', $paper) }}" class="btn btn-secondary">Question paper</a>
            <button type="button" data-print class="btn btn-primary"><x-icon name="printer" size="4" /> Print</button>
        </div>
    </div>

    @foreach ($sets as $set => $built)
        <main class="paper-sheet mx-auto mb-6 max-w-[210mm] p-[12mm] {{ ! $loop->first ? 'page-break' : '' }}" lang="{{ $paper->isUrdu() ? 'ur' : 'en' }}" style="--paper-size: {{ (int) $layout['font_size'] }}px">
            @include('school.papers._header', ['subtitle' => $w['key'], 'showFields' => false, 'set' => $set])
            <p class="no-print mt-2 text-xs text-muted" dir="ltr">Confidential: for teachers only. {{ $sets->count() > 1 ? "This key is for set {$set}; each set has its own key." : '' }}</p>

            @php $objective = collect($built['key'])->filter(fn ($k) => $k['answer'] !== null); @endphp
            @if ($objective->isNotEmpty())
                <h2 class="section-head"><span>{{ $paper->isUrdu() ? 'معروضی سوالات' : 'Objective answers' }}</span><span>{{ $fmt($objective->sum('marks')) }}</span></h2>
                <div class="mt-2 grid grid-cols-4 gap-1 sm:grid-cols-5">
                    @foreach ($objective as $k)
                        <div class="flex items-baseline gap-2 border border-black px-2 py-1 {{ $k['type'] === 'matching' ? 'col-span-4 sm:col-span-5' : '' }}"><span class="font-semibold">{{ $k['number'] }}.</span><bdi class="font-bold">{{ $k['answer'] }}</bdi></div>
                    @endforeach
                </div>
            @endif

            @php
                // Each section's questions with full answers (MCQ answers are listed again with the option text).
                $byNumber = collect($built['key'])->keyBy('number');
            @endphp
            @foreach ($built['sections'] as $part)
                <section>
                    <div class="section-head"><span>{{ $part['section']->title }}</span><bdi>{{ $part['summary'] }}</bdi></div>
                    <ol>
                        @foreach ($part['questions'] as $row)
                            @php $q = $row['q']; $k = $byNumber[$row['number']]; @endphp
                            <li class="q-row">
                                <span class="font-semibold">{{ $row['number'] }}.</span>
                                <div class="min-w-0">
                                    <div class="paper-prose text-[.92em] text-[#444]">{!! $q->body !!}</div>
                                    <div class="mt-1 flex gap-2">
                                        <span class="font-semibold">{{ $w['answer'] }}:</span>
                                        <div class="paper-prose key-answer min-w-0">
                                            @if ($k['type'] === 'mcq')<strong>{{ $k['answer'] }}</strong> {!! $k['detail'] !!}
                                            @elseif ($k['answer'] !== null)<strong>{{ $k['answer'] }}</strong>
                                            @elseif (trim(strip_tags($k['detail'], '<img>')) !== ''){!! $k['detail'] !!}
                                            @else<span class="text-[#777]">—</span>@endif
                                        </div>
                                    </div>
                                </div>
                                <bdi class="q-marks">({{ $fmt($q->marks) }})</bdi>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endforeach
        </main>
    @endforeach
</body>
</html>
