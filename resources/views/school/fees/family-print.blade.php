<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head', ['title' => 'Family fee vouchers', 'index' => false])
    <style>
        @media print { .no-print { display: none !important; } body { background: #fff !important; } .voucher { break-inside: avoid; box-shadow: none !important; } @page { size: A4 landscape; margin: 8mm; } }
    </style>
</head>
<body class="bg-canvas p-4">
    <div class="no-print mx-auto mb-4 flex max-w-6xl flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ $single && $families->isNotEmpty() ? route('school.families.show', $families->first()) : route('school.families.index') }}" class="btn btn-ghost"><x-icon name="arrow-left" size="4" /> Back</a>
            <p class="text-sm text-body">{{ $families->count() }} family {{ str('voucher')->plural($families->count()) }}{{ $month ? ', families with a voucher for '.$month->format('F Y') : '' }}, 3 copies each (bank, school, parent). Each lists everything the family owes.</p>
        </div>
        <button type="button" data-print class="btn btn-primary"><x-icon name="printer" size="4" /> Print</button>
    </div>
    @forelse ($families as $family)
        @php
            $rows = $invoices[$family->id] ?? collect();
            $unfined = $rows->filter(fn ($i) => (float) $i->fine == 0.0);
            $nowLate = $lateFee > 0 ? $unfined->filter(fn ($i) => $i->isOverdue())->count() * $lateFee : 0;
            $laterLate = $lateFee > 0 ? $unfined->reject(fn ($i) => $i->isOverdue())->count() * $lateFee : 0;
            $owed = $rows->sum(fn ($i) => $i->balance());
            $due = $rows->max('due_date');
        @endphp
        <div class="voucher mx-auto mb-4 grid max-w-6xl gap-3 bg-white p-3 text-[11px] leading-snug text-ink sm:grid-cols-3">
            @foreach (['Bank copy', 'School copy', 'Parent copy'] as $copy)
                <div class="rounded border border-dashed border-line-strong p-3">
                    <div class="flex items-start justify-between gap-2 border-b border-line pb-2">
                        <div class="min-w-0"><p class="text-xs font-bold break-words">{{ $school->name }}</p><p class="text-muted">{{ $school->address }}</p></div>
                        <span class="shrink-0 rounded bg-ink px-1.5 py-0.5 text-[10px] font-semibold text-white">{{ $copy }}</span>
                    </div>
                    <p class="mt-2 text-center text-[10px] font-semibold tracking-wide uppercase">Family fee voucher</p>
                    <dl class="mt-1 grid grid-cols-[auto_1fr] gap-x-2 gap-y-0.5">
                        <dt class="text-muted">Family no.</dt><dd class="font-mono font-semibold">{{ $family->code }}</dd>
                        <dt class="text-muted">Parent</dt><dd class="font-semibold">{{ $family->headName() }}</dd>
                        @if ($family->mainPhone())<dt class="text-muted">Phone</dt><dd>{{ $family->mainPhone() }}</dd>@endif
                        <dt class="text-muted">Issued</dt><dd>{{ today()->format('d M Y') }}</dd>
                        <dt class="text-muted">Due date</dt><dd class="font-semibold">{{ $due?->format('d M Y') }}</dd>
                    </dl>
                    <table class="mt-2 w-full">
                        <thead><tr class="border-b border-line text-left text-muted"><th class="py-0.5 font-normal">Child, for</th><th class="py-0.5 text-right font-normal">Amount</th></tr></thead>
                        @foreach ($rows->groupBy('student_id') as $childRows)
                            @php $child = $childRows->first()->student; @endphp
                            <tr><td colspan="2" class="pt-1 font-semibold">{{ $child->name }} <span class="font-normal text-muted">· {{ $child->classLabel() }}, {{ $child->admission_no }}</span></td></tr>
                            @foreach ($childRows as $inv)
                                <tr>
                                    <td class="pl-2">{{ $inv->title }} <span class="text-muted">{{ $inv->invoice_no }}{{ (float) $inv->discount > 0 ? ', less '.number_format((float) $inv->discount).($inv->discount_note ? ' ('.$inv->discount_note.')' : '') : '' }}{{ (float) $inv->paid > 0 ? ', paid '.number_format((float) $inv->paid) : '' }}</span></td>
                                    <td class="text-right tabular">{{ number_format($inv->balance()) }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                        @if ($nowLate > 0)<tr><td>Late fee (overdue vouchers)</td><td class="text-right tabular">{{ number_format($nowLate) }}</td></tr>@endif
                        <tr class="border-t border-ink font-bold"><td class="pt-1">Payable by due date</td><td class="pt-1 text-right tabular">{{ money($owed + $nowLate) }}</td></tr>
                        @if ($laterLate > 0)<tr class="text-muted"><td>After due date</td><td class="text-right tabular">{{ money($owed + $nowLate + $laterLate) }}</td></tr>@endif
                    </table>
                    @include('school.fees._pay-to')
                    <p class="mt-4 border-t border-line pt-1 text-right text-muted">Signature & stamp</p>
                </div>
            @endforeach
        </div>
    @empty
        <p class="text-center text-sm text-muted">No family owes anything{{ $month ? ' for '.$month->format('F Y') : '' }}.</p>
    @endforelse
</body>
</html>
