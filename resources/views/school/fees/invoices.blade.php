<x-layouts.school heading="Fees" subheading="Every voucher. Filter, then print the ones you need.">
    <x-slot:actions>
        <a href="{{ route('school.fees.print', request()->query()) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" size="4" /> Print these</a>
        <a href="{{ route('school.fees.family.print', array_filter(['month' => $filters['month'] ?? null, 'section_id' => $filters['section_id'] ?? null])) }}" target="_blank" class="btn btn-secondary" title="One slip per family with every child's dues"><x-icon name="home-alt" size="4" /> Family vouchers</a>
    </x-slot:actions>
    @include('school.fees._nav')

    <form method="GET" class="mb-4 grid gap-3 md:grid-cols-[1fr_auto_auto_auto_auto]">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Voucher no., student or admission no." class="input" aria-label="Search">
        <input type="month" name="month" value="{{ $filters['month'] ?? '' }}" class="input md:w-40" aria-label="Month">
        @include('school.partials.section-select', ['name' => 'section_id', 'groups' => $groups, 'value' => $filters['section_id'] ?? null, 'placeholder' => 'All classes', 'class' => 'md:w-44'])
        <select name="status" class="input md:w-36" aria-label="Status">
            <option value="">Any status</option>
            <option value="open" @selected(($filters['status'] ?? '') === 'open')>Not fully paid</option>
            @foreach (\App\Models\FeeInvoice::STATUSES as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach
        </select>
        <button class="btn btn-secondary">Filter</button>
    </form>

    <div class="card">
        @if ($invoices->isEmpty())
            <p class="px-5 py-14 text-center text-sm text-muted">No vouchers found. <a href="{{ route('school.fees.generate') }}" class="font-semibold text-brand-text underline">Make vouchers</a></p>
        @else
            <ul class="divide-y divide-line md:hidden">
                @foreach ($invoices as $inv)
                    <li><a href="{{ route('school.fees.student', $inv->student_id) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-canvas">
                        <span class="min-w-0 flex-1"><span class="block truncate font-medium text-ink">{{ $inv->student?->name }}</span><span class="block truncate text-xs text-muted">{{ $inv->title }}, due {{ $inv->due_date->format('j M') }}</span></span>
                        <span class="text-right"><span class="block font-semibold text-ink tabular">{{ money($inv->total) }}</span><span class="badge {{ $inv->statusBadge() }}">{{ \App\Models\FeeInvoice::STATUSES[$inv->status] }}</span></span>
                    </a></li>
                @endforeach
            </ul>
            <div class="table-wrap hidden md:block">
                <table class="table">
                    <thead><tr><th>Voucher</th><th>Student</th><th>Class</th><th>For</th><th>Due</th><th class="text-right">Amount</th><th class="text-right">Paid</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($invoices as $inv)
                            <tr class="relative">
                                <td class="tabular">{{ $inv->invoice_no }}</td>
                                <td><a href="{{ route('school.fees.student', $inv->student_id) }}" class="font-medium text-ink after:absolute after:inset-0 hover:text-brand-text">{{ $inv->student?->name }}</a></td>
                                <td>{{ $inv->student?->classLabel() }}</td>
                                <td>{{ $inv->title }}</td>
                                <td class="tabular {{ $inv->isOverdue() ? 'font-medium text-danger' : '' }}">{{ $inv->due_date->format('j M Y') }}</td>
                                <td class="text-right font-medium text-ink tabular">{{ money($inv->total) }}</td>
                                <td class="text-right tabular">{{ (float) $inv->paid > 0 ? money($inv->paid) : '—' }}</td>
                                <td><span class="badge {{ $inv->statusBadge() }}">{{ \App\Models\FeeInvoice::STATUSES[$inv->status] }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($invoices->hasPages())<div class="border-t border-line px-4 py-3">{{ $invoices->links() }}</div>@endif
        @endif
    </div>
</x-layouts.school>
