<?php

namespace App\Http\Controllers\School\Money;

use App\Http\Controllers\Controller;
use App\Models\FeeHead;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentFeeHead;
use App\Services\School\FeeService;
use App\Support\Activity;
use App\Support\Notify;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fees: overview, fee setup, monthly vouchers, voucher list / printing and defaulters.
 */
class FeeController extends Controller
{
    public function index(): View
    {
        $month = today()->startOfMonth();
        $thisMonth = FeeInvoice::query()->where('status', '!=', 'cancelled')->whereOn('month', $month);

        return view('school.fees.index', [
            'month' => $month,
            'billed' => (float) (clone $thisMonth)->sum('total'),
            'collectedMonth' => (float) FeePayment::query()->whereBetween('paid_on', [$month->toDateString(), today()->toDateString()])->sum('amount'),
            'collectedToday' => (float) FeePayment::query()->whereOn('paid_on', today())->sum('amount'),
            'outstanding' => (float) FeeInvoice::query()->open()->sum(DB::raw('total - paid')),
            'defaulters' => FeeInvoice::query()->open()->whereOn('due_date', '<', today())->distinct()->count('student_id'),
            'generated' => (clone $thisMonth)->count(),
            'students' => Student::query()->active()->count(),
            // One line per receipt (a receipt can pay several vouchers, or several children of a family).
            'recent' => FeePayment::query()->with('student')->latest('id')->limit(60)->get()->groupBy('receipt_no')->take(8),
            'hasSetup' => FeeStructure::query()->exists(),
        ]);
    }

    /** Fee heads, amounts per class, due day and late fee on one screen. */
    public function setup(): View
    {
        if (! FeeHead::query()->exists()) {
            foreach (FeeHead::STANDARD as $i => $head) {
                FeeHead::create(['name' => $head[0], 'frequency' => $head[1], 'optional' => $head[2] ?? false, 'sort_order' => $i]);
            }
        }

        return view('school.fees.setup', [
            'heads' => FeeHead::query()->orderBy('sort_order')->orderBy('name')->get(),
            'classes' => SchoolClass::query()->ordered()->get(),
            'amounts' => FeeStructure::query()->get()->mapWithKeys(fn ($r) => [$r->class_id.'-'.$r->fee_head_id => (float) $r->amount]),
            'dueDay' => FeeService::dueDay(),
            'lateFee' => FeeService::lateFee(),
            'siblingRates' => FeeService::siblingRates(),
            'pay' => FeeService::payTo(),
            'takers' => StudentFeeHead::query()->join('students', 'students.id', '=', 'student_fee_heads.student_id')->where('students.status', 'active')
                ->selectRaw('fee_head_id, count(*) as n')->groupBy('fee_head_id')->pluck('n', 'fee_head_id'),
        ]);
    }

    public function saveSetup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['array'],
            'amount.*.*' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'due_day' => ['required', 'integer', 'min:1', 'max:28'],
            'late_fee' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'sibling_2' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sibling_3' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'account_title' => ['nullable', 'string', 'max:80'],
            'account_no' => ['nullable', 'string', 'max:40'],
            'pay_note' => ['nullable', 'string', 'max:160'],
        ]);
        $classIds = SchoolClass::query()->pluck('id')->all();
        $headIds = FeeHead::query()->pluck('id')->all();

        DB::transaction(function () use ($data, $classIds, $headIds) {
            foreach ($data['amount'] ?? [] as $classId => $row) {
                foreach ($row as $headId => $amount) {
                    if (! in_array((int) $classId, $classIds, true) || ! in_array((int) $headId, $headIds, true)) {
                        continue;
                    }
                    $amount === null || (float) $amount == 0.0
                        ? FeeStructure::query()->where('class_id', $classId)->where('fee_head_id', $headId)->delete()
                        : FeeStructure::updateOrCreate(['class_id' => (int) $classId, 'fee_head_id' => (int) $headId], ['amount' => (float) $amount]);
                }
            }
        });

        current_school()->putSettings([
            'fees.due_day' => (int) $data['due_day'],
            'fees.late_fee' => (float) ($data['late_fee'] ?? 0),
            'fees.sibling_2' => (float) ($data['sibling_2'] ?? 0),
            'fees.sibling_3' => (float) ($data['sibling_3'] ?? 0),
            'fees.bank_name' => $data['bank_name'] ?? null,
            'fees.account_title' => $data['account_title'] ?? null,
            'fees.account_no' => $data['account_no'] ?? null,
            'fees.pay_note' => $data['pay_note'] ?? null,
        ]);
        Activity::log('fees.setup', 'Updated fee structure');

        return back()->with('success', 'Fee structure saved.');
    }

    public function storeHead(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('fee_heads')->where('school_id', current_school()->id)],
            'frequency' => ['required', Rule::in(array_keys(FeeHead::FREQUENCIES))],
        ]);
        FeeHead::create($data + ['optional' => $request->boolean('optional'), 'sort_order' => (int) FeeHead::query()->max('sort_order') + 1]);

        return back()->with('success', "{$data['name']} added.");
    }

    /** Switch a fee between "every student of the class" and "only students given it". */
    public function updateHead(Request $request, FeeHead $head): RedirectResponse
    {
        $head->update(['optional' => $request->boolean('optional')]);
        Activity::log('fees.setup', $head->name.($head->optional ? ' is now only for students who take it' : ' is now for every student of the class'));

        return back()->with('success', $head->optional
            ? "{$head->name} is now only for students who take it. Tick it on each such student's fee page."
            : "{$head->name} is now charged to every student of the class.");
    }

    public function destroyHead(FeeHead $head): RedirectResponse
    {
        $head->delete();

        return back()->with('success', "{$head->name} removed. Vouchers already made keep it.");
    }

    public function generateForm(): View
    {
        return view('school.fees.generate', [
            'heads' => FeeHead::query()->orderBy('sort_order')->get(),
            'groups' => Section::grouped(),
            'dueDay' => FeeService::dueDay(),
        ]);
    }

    public function generate(Request $request, FeeService $fees): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'due_date' => ['required', 'date'],
            'heads' => ['required', 'array', 'min:1'],
            'heads.*' => ['integer'],
            'section_id' => ['nullable', 'integer'],
        ], ['heads.required' => 'Tick at least one fee to include.']);

        $students = Student::query()->active()->when($data['section_id'] ?? null, fn ($q, $id) => $q->where('section_id', $id))->get();
        $lastBefore = (int) FeeInvoice::query()->max('id');
        $result = $fees->generateMonth($students, Carbon::createFromFormat('!Y-m', $data['month']), Carbon::parse($data['due_date']), $data['heads'], $request->user('school')->id);

        // Parents: each child's new voucher, with what is due and by when
        FeeInvoice::query()->where('id', '>', $lastBefore)->with(['student.guardians' => fn ($q) => $q->where('is_active', true)])->get()
            ->each(fn (FeeInvoice $inv) => $inv->student && $inv->student->guardians->isNotEmpty() && Notify::users(
                $inv->student->guardians->pluck('id'), 'fee', $inv->title.' of '.$inv->student->name,
                money($inv->total).' due by '.$inv->due_date->format('d M Y').'. Print the voucher or pay at the school.',
                route('school.parent.child', $inv->student, false).'#fees'));
        Activity::log('fees.generated', "Generated {$result['created']} fee vouchers for ".Carbon::createFromFormat('!Y-m', $data['month'])->format('F Y'));

        return redirect()->route('school.fees.invoices', ['month' => $data['month']])->with('success', "{$result['created']} vouchers made."
            .($result['skipped'] ? " {$result['skipped']} skipped (already have one for this month, or no fee set for their class)." : ''));
    }

    public function invoices(Request $request): View
    {
        $filters = $this->invoiceFilters($request);

        return view('school.fees.invoices', [
            'invoices' => $this->filteredInvoices($filters)->with('student.schoolClass', 'student.section')->latest('due_date')->latest('id')->paginate(30)->withQueryString(),
            'filters' => $filters,
            'groups' => Section::grouped(),
        ]);
    }

    /** Printable vouchers (3 copies each: bank, school, parent). */
    public function print(Request $request): View
    {
        $filters = $this->invoiceFilters($request);
        $invoices = $this->filteredInvoices($filters)->with('items', 'student.schoolClass', 'student.section')->orderBy('student_id')->limit(500)->get();
        $arrears = FeeInvoice::query()->open()->whereIn('student_id', $invoices->pluck('student_id'))
            ->get()->groupBy('student_id');

        return view('school.fees.print', ['invoices' => $invoices, 'arrears' => $arrears, 'school' => current_school()]);
    }

    public function defaulters(Request $request): View|StreamedResponse
    {
        $sectionId = $request->integer('section_id') ?: null;
        $overdue = FeeInvoice::query()->open()->whereOn('due_date', '<', today())
            ->when($sectionId, fn ($q) => $q->whereIn('student_id', Student::query()->where('section_id', $sectionId)->select('id')));
        $grouped = (clone $overdue)->selectRaw('student_id, sum(total - paid) as owed, count(*) as vouchers, min(due_date) as since')
            ->groupBy('student_id')->orderByDesc('owed');

        if ($request->query('export')) {
            $rows = $grouped->get();
            $students = Student::query()->with('schoolClass', 'section')->whereIn('id', $rows->pluck('student_id'))->get()->keyBy('id');

            return response()->streamDownload(function () use ($rows, $students) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Admission no', 'Name', 'Class', 'Father', 'Phone', 'Vouchers', 'Owed', 'Unpaid since']);
                foreach ($rows as $r) {
                    $s = $students[$r->student_id] ?? null;
                    fputcsv($out, [$s?->admission_no, $s?->name, $s?->classLabel(), $s?->father_name, $s?->parentPhone(), $r->vouchers, round((float) $r->owed, 2), $r->since]);
                }
                fclose($out);
            }, 'fee-defaulters-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
        }

        // A big school can have hundreds of defaulters: 50 a page, biggest first; totals for all of them.
        $rows = $grouped->paginate(50)->withQueryString();

        return view('school.fees.defaulters', [
            'rows' => $rows,
            'students' => Student::query()->with('schoolClass', 'section')->whereIn('id', $rows->pluck('student_id'))->get()->keyBy('id'),
            'total' => ['students' => (clone $overdue)->distinct()->count('student_id'), 'owed' => (float) (clone $overdue)->sum(DB::raw('total - paid'))],
            'groups' => Section::grouped(),
            'sectionId' => $sectionId,
        ]);
    }

    protected function invoiceFilters(Request $request): array
    {
        return $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'section_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in([...array_keys(FeeInvoice::STATUSES), 'open'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
    }

    protected function filteredInvoices(array $filters)
    {
        return FeeInvoice::query()
            ->when($filters['month'] ?? null, fn ($q, $m) => $q->whereOn('month', Carbon::createFromFormat('!Y-m', $m)))
            ->when($filters['section_id'] ?? null, fn ($q, $id) => $q->whereHas('student', fn ($s) => $s->where('section_id', $id)))
            ->when(($filters['status'] ?? null) === 'open', fn ($q) => $q->open())
            ->when(in_array($filters['status'] ?? null, array_keys(FeeInvoice::STATUSES), true), fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($q) => $q->where('invoice_no', 'like', "%{$t}%")
                ->orWhereHas('student', fn ($s) => $s->where('name', 'like', "%{$t}%")->orWhere('admission_no', 'like', "%{$t}%"))));
    }
}
