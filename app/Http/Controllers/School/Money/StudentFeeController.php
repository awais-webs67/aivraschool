<?php

namespace App\Http\Controllers\School\Money;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\FeeHead;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\Student;
use App\Models\StudentFeeHead;
use App\Services\School\FeeService;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * One student's fees: vouchers, payments, collecting money, receipts and one-off vouchers.
 */
class StudentFeeController extends Controller
{
    /** Find a student at the fee counter. */
    public function search(Request $request): View|RedirectResponse
    {
        $q = trim((string) $request->query('q'));

        // A family no. opens the family's fees: all children on one page.
        if ($q !== '' && ($family = Family::query()->where('code', strtoupper($q))->first())) {
            return redirect()->to(route('school.families.show', $family).'#fees');
        }

        $results = $q === '' ? collect() : Student::query()->with('schoolClass', 'section', 'family')
            ->where(fn ($s) => $s->where('name', 'like', "%{$q}%")->orWhere('admission_no', $q)->orWhere('father_phone', 'like', "%{$q}%"))
            ->orderBy('name')->limit(30)->get();

        if ($results->count() === 1) {
            return redirect()->route('school.fees.student', $results->first());
        }

        return view('school.fees.search', ['q' => $q, 'results' => $results]);
    }

    public function show(Student $student): View
    {
        return view('school.fees.student', [
            'student' => $student->load('schoolClass', 'section'),
            'invoices' => FeeInvoice::query()->with('items')->where('student_id', $student->id)->latest('due_date')->latest('id')->limit(36)->get(),
            'payments' => FeePayment::query()->where('student_id', $student->id)->latest('paid_on')->latest('id')->limit(30)->get()->groupBy('receipt_no'),
            'balance' => FeeService::balanceOf($student),
            'lateFee' => FeeService::lateFee(),
            'heads' => FeeHead::query()->orderBy('sort_order')->get(),
            'siblings' => $student->siblings()->filter(fn ($s) => $s->status === 'active')->map(fn ($s) => [$s, FeeService::balanceOf($s)]),
            'family' => $student->family,
            'optionalHeads' => FeeHead::query()->where('optional', true)->orderBy('sort_order')->get(),
            'taken' => StudentFeeHead::query()->where('student_id', $student->id)->get()->keyBy('fee_head_id'),
            'classAmounts' => FeeStructure::query()->where('class_id', $student->class_id)->pluck('amount', 'fee_head_id'),
        ]);
    }

    /** The optional charges (transport…) this student takes, each at the class amount or their own. */
    public function charges(Request $request, Student $student): RedirectResponse
    {
        $heads = FeeHead::query()->where('optional', true)->get();
        $data = $request->validate([
            'take' => ['array'],
            'amount' => ['array'],
            'amount.*' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ]);

        foreach ($heads as $head) {
            if (isset($data['take'][$head->id])) {
                $amount = $data['amount'][$head->id] ?? null;
                StudentFeeHead::updateOrCreate(['student_id' => $student->id, 'fee_head_id' => $head->id], ['amount' => $amount === null || $amount === '' ? null : (float) $amount]);
            } else {
                StudentFeeHead::query()->where('student_id', $student->id)->where('fee_head_id', $head->id)->delete();
            }
        }
        Activity::log('fees.charges', "Updated the extra charges of {$student->name}", $student);

        return back()->with('success', "Extra charges of {$student->name} saved. They apply from the next vouchers made.");
    }

    public function collect(Request $request, Student $student, FeeService $fees): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'method' => ['required', Rule::in(array_keys(FeePayment::METHODS))],
            'reference' => ['nullable', 'string', 'max:80'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
        ]);

        try {
            $payments = $fees->collect($student, (float) $data['amount'], $data['method'], $data['reference'] ?? null, Carbon::parse($data['paid_on']), $request->user('school')->id, ! $request->boolean('waive_fine'));
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        $receipt = $payments->first()->receipt_no;
        Activity::log('fees.collected', 'Received '.money($data['amount'])." from {$student->name} (receipt {$receipt})", $student);

        return redirect()->route('school.fees.student', $student)->with('success', 'Payment saved. Receipt '.$receipt.'.')->with('receipt', $receipt);
    }

    public function receipt(string $receipt): View
    {
        $payments = FeePayment::query()->with('invoice', 'student.schoolClass', 'student.section', 'student.family', 'receiver')->where('receipt_no', $receipt)->get();
        abort_if($payments->isEmpty(), 404);

        // One payment for several children of a family: a family receipt.
        $student = $payments->first()->student;
        $family = $payments->pluck('student_id')->unique()->count() > 1 ? $student?->family : null;

        return view('school.fees.receipt', [
            'payments' => $payments, 'student' => $student, 'family' => $family, 'school' => current_school(),
            'balance' => $family ? FeeService::balanceOfFamily($family) : FeeService::balanceOf($student),
        ]);
    }

    /** A one-off voucher, e.g. admission fee or a book charge. */
    public function custom(Request $request, Student $student, FeeService $fees): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'due_date' => ['required', 'date'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['nullable', 'string', 'max:120'],
            'lines.*.amount' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'apply_discount' => ['nullable', 'boolean'],
        ]);
        $lines = collect($data['lines'])->filter(fn ($l) => filled($l['description'] ?? null) && (float) ($l['amount'] ?? 0) > 0)
            ->map(fn ($l) => ['description' => $l['description'], 'amount' => (float) $l['amount'], 'fee_head_id' => FeeHead::query()->where('name', $l['description'])->value('id')])
            ->values()->all();

        if ($lines === []) {
            return back()->withInput()->withErrors(['lines' => 'Add at least one line with an amount.']);
        }

        $invoice = $fees->createInvoice($student, $lines, $data['title'], Carbon::parse($data['due_date']), null, $request->user('school')->id, $request->boolean('apply_discount'));
        Activity::log('fees.voucher', "Made voucher {$invoice->invoice_no} for {$student->name} (".money($invoice->total).')', $invoice);

        return back()->with('success', "Voucher {$invoice->invoice_no} made.");
    }

    /** Cancel a voucher nobody has paid anything on. */
    public function cancel(FeeInvoice $invoice): RedirectResponse
    {
        abort_if((float) $invoice->paid > 0, 422, 'Part of this voucher is paid, so it cannot be cancelled.');
        $invoice->update(['status' => 'cancelled']);
        Activity::log('fees.cancelled', "Cancelled voucher {$invoice->invoice_no}", $invoice);

        return back()->with('success', "Voucher {$invoice->invoice_no} cancelled.");
    }
}
