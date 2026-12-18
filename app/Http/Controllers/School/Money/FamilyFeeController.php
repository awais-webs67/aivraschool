<?php

namespace App\Http\Controllers\School\Money;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\Student;
use App\Services\School\FeeService;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Fees for a whole family: one family voucher (all children's dues on one slip) and one payment.
 */
class FamilyFeeController extends Controller
{
    public function collect(Request $request, Family $family, FeeService $fees): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'method' => ['required', Rule::in(array_keys(FeePayment::METHODS))],
            'reference' => ['nullable', 'string', 'max:80'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
        ]);

        try {
            $payments = $fees->collectFamily($family, (float) $data['amount'], $data['method'], $data['reference'] ?? null, Carbon::parse($data['paid_on']), $request->user('school')->id, ! $request->boolean('waive_fine'));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        $receipt = $payments->first()->receipt_no;
        Activity::log('fees.collected', 'Received '.money($data['amount'])." from family {$family->code} ({$family->headName()}, receipt {$receipt})", $family);

        return redirect()->to(route('school.families.show', $family).'#fees')->with('success', 'Payment saved. Receipt '.$receipt.'.')->with('receipt', $receipt);
    }

    /**
     * Family vouchers: one slip per family listing every child's unpaid vouchers, 3 copies (bank, school, parent).
     * One family (?family=id), or every family that owes, optionally only this month's vouchers or one class.
     */
    public function print(Request $request): View
    {
        $filters = $request->validate([
            'family' => ['nullable', 'integer'],
            'month' => ['nullable', 'date_format:Y-m'],
            'section_id' => ['nullable', 'integer'],
        ]);
        $month = filled($filters['month'] ?? null) ? Carbon::createFromFormat('!Y-m', $filters['month']) : null;

        // Families with an unpaid voucher (of this month, if one is chosen). The slip lists everything they owe.
        $owing = Student::query()->whereNotNull('family_id')
            ->when($filters['family'] ?? null, fn ($q, $id) => $q->where('family_id', $id))
            ->when($filters['section_id'] ?? null, fn ($q, $id) => $q->whereIn('family_id', Student::query()->active()->where('section_id', $id)->select('family_id')))
            ->whereIn('id', FeeInvoice::query()->open()->when($month, fn ($q) => $q->whereDate('month', $month))->select('student_id'))
            ->distinct()->limit(500)->pluck('family_id');

        $families = Family::query()->whereIn('id', $owing)->orderBy('code')->get();
        $invoices = FeeInvoice::query()->open()->with('items', 'student.schoolClass', 'student.section')
            ->whereHas('student', fn ($s) => $s->whereIn('family_id', $families->pluck('id')))
            ->orderBy('due_date')->orderBy('id')->get()
            ->groupBy(fn ($inv) => $inv->student->family_id);

        return view('school.fees.family-print', [
            'families' => $families,
            'invoices' => $invoices,
            'month' => $month,
            'school' => current_school(),
            'lateFee' => FeeService::lateFee(),
            'single' => filled($filters['family'] ?? null),
        ]);
    }
}
