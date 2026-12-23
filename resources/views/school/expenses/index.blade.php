<x-layouts.school heading="Expenses" :subheading="'Spending in '.$month->format('F Y').'.'">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" data-toggle="#new-expense"><x-icon name="plus" size="4" /> Add expense</button>
    </x-slot:actions>

    <form id="new-expense" method="POST" action="{{ route('school.expenses.store') }}" enctype="multipart/form-data" class="card mb-6" @unless ($errors->any()) hidden @endunless>
        @csrf
        <div class="card-header"><h2 class="card-title">Add expense</h2></div>
        <div class="card-body grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-form.input name="spent_on" type="date" label="Date" :value="today()->toDateString()" required />
            <div>
                <x-form.input name="category" label="Category" list="expense-categories" required maxlength="60" placeholder="e.g. Utilities" />
                <datalist id="expense-categories">@foreach ($categories as $c)<option value="{{ $c }}">@endforeach</datalist>
            </div>
            <x-form.input name="amount" type="number" min="0.01" step="0.01" :label="'Amount ('.current_school()->currencyCode().')'" required />
            <x-form.input name="description" label="What for" required maxlength="200" placeholder="e.g. Electricity bill for November" class="sm:col-span-2" />
            <x-form.input name="paid_to" label="Paid to" maxlength="120" />
            <x-form.select name="method" label="Paid by" :options="\App\Models\Expense::METHODS" value="cash" required />
            <x-form.input name="reference" label="Bill / cheque no." maxlength="80" />
            <div>
                <label for="receipt" class="label">Receipt (optional)</label>
                <input id="receipt" type="file" name="receipt" accept=".pdf,image/*" class="input py-2">
                @error('receipt')<p class="error">{{ $message }}</p>@else<p class="hint">PDF or photo, up to 5 MB.</p>@enderror
            </div>
        </div>
        <div class="flex justify-end gap-2 border-t border-line px-5 py-4">
            <button type="button" class="btn btn-ghost" data-toggle="#new-expense">Cancel</button>
            <button class="btn btn-primary">Save expense</button>
        </div>
    </form>

    <div class="grid grid-cols-1 sm:grid-cols-3">
        <x-stat label="Spent this month" :value="money($total)" icon="calculator" />
        <x-stat label="Fees collected" :value="money($collected)" icon="banknotes" />
        <x-stat label="Left over" :value="money($collected - $total)" icon="chart" :tone="$collected - $total < 0 ? 'danger' : 'success'" hint="Fees collected less expenses" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <section class="card xl:col-span-2">
            <form method="GET" class="flex flex-wrap gap-2 border-b border-line p-4">
                <input type="month" name="month" value="{{ $month->format('Y-m') }}" class="input w-40" aria-label="Month">
                <select name="category" class="input w-48" aria-label="Category">
                    <option value="">All categories</option>
                    @foreach ($categories as $c)<option value="{{ $c }}" @selected(($filters['category'] ?? '') === $c)>{{ $c }}</option>@endforeach
                </select>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search" class="input min-w-0 flex-1" aria-label="Search">
                <button class="btn btn-secondary">Filter</button>
                <a data-no-progress href="{{ route('school.expenses.export', request()->query()) }}" class="btn btn-ghost" title="Export CSV"><x-icon name="download" size="4" /><span class="sr-only">Export CSV</span></a>
            </form>
            <ul class="divide-y divide-line">
                @forelse ($expenses as $e)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3">
                        <span class="w-16 shrink-0 text-sm text-muted tabular">{{ $e->spent_on->format('j M') }}</span>
                        <div class="min-w-[12rem] flex-1">
                            <p class="font-medium text-ink">{{ $e->description }}</p>
                            <p class="text-xs text-muted">{{ $e->category }}{{ $e->paid_to ? ', to '.$e->paid_to : '' }}, {{ \App\Models\Expense::METHODS[$e->method] ?? $e->method }}{{ $e->reference ? ' '.$e->reference : '' }}{{ $e->recorder ? ', added by '.$e->recorder->name : '' }}</p>
                        </div>
                        @if ($e->receipt_path)<a href="{{ route('school.expenses.receipt', $e) }}" data-no-progress class="btn btn-ghost btn-sm" title="Download receipt"><x-icon name="download" size="4" /> Receipt</a>@endif
                        <p class="w-28 text-right font-semibold text-ink tabular">{{ money($e->amount) }}</p>
                        <form method="POST" action="{{ route('school.expenses.destroy', $e) }}" data-confirm="Delete this expense of {{ money($e->amount) }}?">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm" title="Delete"><x-icon name="trash" size="4" /><span class="sr-only">Delete</span></button></form>
                    </li>
                @empty
                    <li class="px-5 py-12 text-center text-sm text-muted">No expenses for {{ $month->format('F Y') }}{{ ($filters['category'] ?? null) ? ' in '.$filters['category'] : '' }}.</li>
                @endforelse
            </ul>
            @if ($expenses->hasPages())<div class="border-t border-line px-4 py-3">{{ $expenses->links() }}</div>@endif
        </section>

        <section class="card self-start">
            <div class="card-header"><h2 class="card-title">By category</h2></div>
            <ul class="card-body space-y-3">
                @php $max = max(1, (float) $byCategory->max('total')); @endphp
                @forelse ($byCategory as $row)
                    <li>
                        <div class="flex justify-between gap-3 text-sm"><span class="truncate text-body">{{ $row->category }}</span><span class="font-semibold text-ink tabular">{{ money($row->total) }}</span></div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-chip"><div class="h-full rounded-full bg-brand" style="width: {{ round($row->total / $max * 100) }}%"></div></div>
                    </li>
                @empty
                    <li class="text-sm text-muted">Nothing spent yet this month.</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts.school>
