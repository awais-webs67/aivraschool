<?php

namespace App\Http\Controllers\School\Money;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\FeePayment;
use App\Support\Activity;
use App\Support\Uploads;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * School expenses: what was spent, on what, with the receipt; shown next to fees collected.
 */
class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        [$month, $filters] = $this->filters($request);
        $inMonth = $this->filtered($month, []);

        return view('school.expenses.index', [
            'expenses' => $this->filtered($month, $filters)->with('recorder')->latest('spent_on')->latest('id')->paginate(30)->withQueryString(),
            'month' => $month,
            'filters' => $filters,
            'total' => (float) (clone $inMonth)->sum('amount'),
            'byCategory' => (clone $inMonth)->groupBy('category')->selectRaw('category, sum(amount) as total, count(*) as n')->orderByDesc('total')->get(),
            'collected' => (float) FeePayment::query()->whereBetween('paid_on', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])->sum('amount'),
            'categories' => collect(Expense::CATEGORIES)->merge(Expense::query()->distinct()->pluck('category'))->unique()->sort()->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'spent_on' => ['required', 'date', 'before_or_equal:today'],
            'category' => ['required', 'string', 'max:60'],
            'description' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'paid_to' => ['nullable', 'string', 'max:120'],
            'method' => ['required', Rule::in(array_keys(Expense::METHODS))],
            'reference' => ['nullable', 'string', 'max:80'],
            'receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $file = $request->file('receipt');

        $expense = Expense::create(collect($data)->except('receipt')->all() + [
            'category' => trim($data['category']),
            'receipt_path' => Uploads::store($file, 'expenses'),
            'receipt_name' => $file?->getClientOriginalName(),
            'recorded_by' => $request->user('school')->id,
        ]);
        Activity::log('expense.added', 'Spent '.money($expense->amount)." on {$expense->category}: {$expense->description}", $expense);

        return redirect()->route('school.expenses.index', ['month' => $expense->spent_on->format('Y-m')])->with('success', 'Expense saved.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        if ($expense->receipt_path) {
            Storage::delete($expense->receipt_path);
        }
        $expense->delete();
        Activity::log('expense.deleted', 'Deleted expense of '.money($expense->amount)." ({$expense->category}: {$expense->description}, {$expense->spent_on->format('j M Y')})");

        return back()->with('success', 'Expense deleted.');
    }

    public function receipt(Expense $expense): Response
    {
        abort_unless($expense->receipt_path && Storage::exists($expense->receipt_path), 404);

        return Storage::download($expense->receipt_path, $expense->receipt_name ?? 'receipt');
    }

    public function export(Request $request): StreamedResponse
    {
        [$month, $filters] = $this->filters($request);
        $rows = $this->filtered($month, $filters)->with('recorder')->orderBy('spent_on')->orderBy('id');

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Category', 'Description', 'Paid to', 'Paid by', 'Reference', 'Amount', 'Recorded by']);
            $rows->each(fn (Expense $e) => fputcsv($out, [
                $e->spent_on->toDateString(), $e->category, $e->description, $e->paid_to, Expense::METHODS[$e->method] ?? $e->method, $e->reference, (float) $e->amount, $e->recorder?->name,
            ]));
            fclose($out);
        }, 'expenses-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return array{0: Carbon, 1: array<string, mixed>} */
    protected function filters(Request $request): array
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'category' => ['nullable', 'string', 'max:60'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return [filled($filters['month'] ?? null) ? Carbon::createFromFormat('!Y-m', $filters['month']) : today()->startOfMonth(), $filters];
    }

    protected function filtered(Carbon $month, array $filters): Builder
    {
        return Expense::query()
            ->whereBetween('spent_on', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($q) => $q->where('description', 'like', "%{$t}%")->orWhere('paid_to', 'like', "%{$t}%")->orWhere('reference', 'like', "%{$t}%")));
    }
}
