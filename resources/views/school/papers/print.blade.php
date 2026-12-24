@php
    $layout = $paper->layout();
    $w = $paper->printWords();
    $time = $paper->durationLabel();
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
@endphp
<!DOCTYPE html>
<html lang="{{ $paper->isUrdu() ? 'ur' : 'en' }}" dir="{{ $paper->isUrdu() ? 'rtl' : 'ltr' }}">
<head>
    @include('partials.head', ['title' => $paper->title.' – '.$school->name, 'index' => false])
    @vite(['resources/css/paper.css', 'resources/js/paper-print.js'])
</head>
<body class="bg-canvas p-4">
    <div class="no-print mx-auto mb-4 flex max-w-[210mm] flex-wrap items-center justify-between gap-2" dir="ltr">
        <a href="{{ route('school.papers.edit', $paper) }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> Back to the paper</a>
        <div class="flex flex-wrap items-center gap-2">
            @if ($paper->status !== 'approved')<span class="badge badge-warning">Not approved yet</span>@endif
            @if ($layout['sets'] > 1)
                @foreach (range(0, $layout['sets'] - 1) as $i)
                    <a href="{{ route('school.papers.print', [$paper, 'set' => chr(65 + $i)]) }}" class="btn {{ $set === chr(65 + $i) ? 'btn-primary' : 'btn-secondary' }} btn-sm">Set {{ chr(65 + $i) }}</a>
                @endforeach
            @endif
            <a href="{{ route('school.papers.key', $paper) }}" class="btn btn-secondary">Answer key</a>
            <button type="button" data-print class="btn btn-primary"><x-icon name="printer" size="4" /> Print</button>
        </div>
    </div>

    <main class="paper-sheet mx-auto max-w-[210mm] p-[12mm]" lang="{{ $paper->isUrdu() ? 'ur' : 'en' }}" style="--paper-size: {{ (int) $layout['font_size'] }}px">
        @include('school.papers._header', ['subtitle' => null, 'showFields' => true])

        @if (trim(strip_tags($paper->instructions ?? '')) !== '')
            <div class="mt-3 text-[.95em]"><span class="font-semibold">{{ $w['instructions'] }}:</span> <div class="paper-prose inline">{!! $paper->instructions !!}</div></div>
        @endif

        @foreach ($sections as $i => $part)
            @php $section = $part['section']; $objective = collect($part['questions'])->every(fn ($r) => in_array($r['q']->type, ['mcq', 'true_false', 'fill', 'matching'], true)); @endphp
            {{-- "Objective part on its own sheet": a new page where the objective sections end --}}
            @if ($i > 0 && $layout['objective_separate'] && ! $objective && ! empty($sections[$i - 1]['objective_page']))
                <div class="page-break"></div>
                @include('school.papers._header', ['subtitle' => null, 'showFields' => false])
            @endif
            @php $sections[$i]['objective_page'] = $objective; @endphp
            <section>
                <div class="section-head"><span>{{ $section->title }}</span>@if ($layout['show_marks'])<bdi class="font-semibold">{{ $part['summary'] }}</bdi>@endif</div>
                @if ($section->instructions)<p class="mt-1 text-[.95em] italic">{{ $section->instructions }}</p>@endif
                <ol class="mt-1">
                    @foreach ($part['questions'] as $row)
                        @php $q = $row['q']; @endphp
                        <li class="q-row">
                            <span class="font-semibold">{{ $row['number'] }}.</span>
                            <div class="min-w-0">
                                <div class="paper-prose">{!! $q->body !!}</div>
                                @if ($q->type === 'mcq')
                                    <ol class="q-options cols-{{ $layout['mcq_columns'] }}">
                                        @foreach ($row['options'] as $o)
                                            <li><span>({{ $o['label'] }})</span><div class="paper-prose min-w-0">{!! $o['html'] !!}</div></li>
                                        @endforeach
                                    </ol>
                                @elseif ($q->type === 'true_false')
                                    <p class="mt-1">{{ $w['true'] }} <span class="bubble align-middle"></span> &nbsp;&nbsp; {{ $w['false'] }} <span class="bubble align-middle"></span></p>
                                @elseif ($q->type === 'matching')
                                    <table class="match mt-1.5 w-full max-w-xl">
                                        <thead><tr><th class="w-1/2 text-start">{{ $w['a'] }}</th><th class="text-start">{{ $w['b'] }}</th></tr></thead>
                                        <tbody>
                                            @foreach ($row['left'] as $k => $left)
                                                <tr><td>{{ $left['label'] }}. {{ $left['text'] }}</td><td>{{ $row['right'][$k]['label'] }}. {{ $row['right'][$k]['text'] }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @endif
                            </div>
                            @if ($layout['show_marks'])<bdi class="q-marks">({{ $fmt($q->marks) }})</bdi>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @endforeach

        @if ($paper->footerLine())<p class="mt-8 text-center font-semibold" dir="auto">{{ $paper->footerLine() }}</p>@endif
    </main>
</body>
</html>
