<?php

namespace App\Services\School;

use App\Models\Family;
use App\Models\FeeHead;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\Student;
use App\Models\StudentFeeHead;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Fee vouchers and payments for the current school.
 */
class FeeService
{
    /** Default day of the month a voucher is due, and the late fee after that day. */
    public static function dueDay(): int
    {
        return (int) current_school()->setting('fees.due_day', 10);
    }

    public static function lateFee(): float
    {
        return (float) current_school()->setting('fees.late_fee', 0);
    }

    /**
     * Sibling discount (% off monthly fees): [2 => for the second child, 3 => for the third and later].
     * The eldest child (highest class) pays the full fee.
     *
     * @return array{2: float, 3: float}
     */
    public static function siblingRates(): array
    {
        return [2 => (float) current_school()->setting('fees.sibling_2', 0), 3 => (float) current_school()->setting('fees.sibling_3', 0)];
    }

    /**
     * The sibling discount (%) of each of the given students, keyed by student id.
     *
     * @return array<int, float>
     */
    public static function siblingDiscounts(Collection $students): array
    {
        $rates = self::siblingRates();
        $familyIds = $students->pluck('family_id')->filter()->unique()->values();

        if (max($rates) <= 0 || $familyIds->isEmpty()) {
            return [];
        }

        $discounts = [];
        Family::query()->whereIn('id', $familyIds)->with('childrenByAge')->get()
            ->each(function (Family $family) use ($rates, &$discounts) {
                foreach ($family->childrenByAge->values() as $i => $child) {
                    $discounts[$child->id] = $i === 0 ? 0.0 : $rates[min($i + 1, 3)];
                }
            });

        return $discounts;
    }

    /**
     * Where parents pay, printed on vouchers (School → Fees → Fee structure). Empty values left out.
     *
     * @return array{bank_name: ?string, account_title: ?string, account_no: ?string, pay_note: ?string}
     */
    public static function payTo(): array
    {
        $school = current_school();

        return collect(['bank_name', 'account_title', 'account_no', 'pay_note'])
            ->mapWithKeys(fn ($k) => [$k => filled($v = $school?->setting('fees.'.$k)) ? (string) $v : null])->all();
    }

    /** What a student's discount is called on a voucher: "Sibling discount 10%", "Scholarship 50%", "Discount 20%". */
    public static function discountNote(Student $student, ?array $siblingDiscounts = null): ?string
    {
        $siblingDiscounts ??= self::siblingDiscounts(collect([$student]));
        $own = (float) $student->fee_discount;
        $sibling = (float) ($siblingDiscounts[$student->id] ?? 0);
        $pct = fn (float $p) => rtrim(rtrim(number_format($p, 2, '.', ''), '0'), '.').'%';

        return match (true) {
            $own <= 0 && $sibling <= 0 => null,
            $sibling > $own => 'Sibling discount '.$pct($sibling),
            filled($student->category) && strcasecmp((string) $student->category, 'Regular') !== 0 => mb_substr($student->category, 0, 40).' '.$pct($own),
            default => 'Discount '.$pct($own),
        };
    }

    /**
     * What a student pays for each fee head this month: the class amounts, and the optional heads
     * (transport…) only when the student takes them, at their own amount or the class's.
     *
     * @param  Collection<int, FeeHead>  $heads  keyed by id
     * @param  Collection<int, Collection<int, FeeStructure>>  $structure  grouped by class id
     * @param  Collection<string, StudentFeeHead>  $taken  keyed "student-head"
     */
    protected static function linesFor(Student $student, Collection $heads, Collection $structure, Collection $taken): array
    {
        $classAmounts = ($structure[$student->class_id] ?? collect())->mapWithKeys(fn ($r) => [$r->fee_head_id => (float) $r->amount]);

        return $heads->sortBy('sort_order')->map(function (FeeHead $head) use ($student, $classAmounts, $taken) {
            if ($head->optional) {
                $mine = $taken[$student->id.'-'.$head->id] ?? null;
                $amount = $mine ? (float) ($mine->amount ?? $classAmounts[$head->id] ?? 0) : 0;
            } else {
                $amount = (float) ($classAmounts[$head->id] ?? 0);
            }

            return $amount > 0 ? ['fee_head_id' => $head->id, 'description' => $head->name, 'amount' => $amount] : null;
        })->filter()->values()->all();
    }

    /** Discount (%) a student gets: their own discount or the sibling discount, whichever is more. */
    public static function discountPercent(Student $student, ?array $siblingDiscounts = null): float
    {
        $siblingDiscounts ??= self::siblingDiscounts(collect([$student]));

        return min(100.0, max((float) $student->fee_discount, (float) ($siblingDiscounts[$student->id] ?? 0)));
    }

    /**
     * Creates the monthly vouchers for the given students. Students who already have a voucher
     * for that month are skipped, so running it twice is safe.
     *
     * @param  list<int>  $headIds  fee heads to bill (default: every monthly head)
     * @return array{created: int, skipped: int}
     */
    public function generateMonth(Collection $students, Carbon $month, Carbon $dueDate, array $headIds, ?int $userId = null): array
    {
        $month = $month->copy()->startOfMonth();
        $heads = FeeHead::query()->whereIn('id', $headIds)->get()->keyBy('id');
        $structure = FeeStructure::query()->whereIn('fee_head_id', $headIds)->get()->groupBy('class_id');
        $taken = StudentFeeHead::query()->whereIn('fee_head_id', $headIds)->whereIn('student_id', $students->pluck('id'))->get()
            ->keyBy(fn ($t) => $t->student_id.'-'.$t->fee_head_id);
        $already = FeeInvoice::query()->whereOn('month', $month)->where('status', '!=', 'cancelled')
            ->whereIn('student_id', $students->pluck('id'))->pluck('student_id')->flip();

        $siblings = self::siblingDiscounts($students);
        $created = $skipped = 0;

        DB::transaction(function () use ($students, $month, $dueDate, $heads, $structure, $taken, $already, $userId, $siblings, &$created, &$skipped) {
            foreach ($students as $student) {
                $lines = self::linesFor($student, $heads, $structure, $taken);

                if (isset($already[$student->id]) || $lines === []) {
                    $skipped++;

                    continue;
                }

                $this->createInvoice($student, $lines, 'Fee for '.$month->format('F Y'), $dueDate, $month, $userId,
                    discountPercent: self::discountPercent($student, $siblings), discountNote: self::discountNote($student, $siblings));
                $created++;
            }
        });

        return compact('created', 'skipped');
    }

    /**
     * The first voucher of a newly admitted student: the chosen fee heads at their class's amounts
     * (admission fee, annual charges, and this month's fee if ticked). A discount (own or sibling)
     * applies to the monthly fees only, never to the admission fee. Null when nothing is due.
     *
     * @param  list<int>  $headIds
     */
    public function admissionVoucher(Student $student, array $headIds, ?int $userId = null): ?FeeInvoice
    {
        $heads = FeeHead::query()->whereIn('id', $headIds)->get()->keyBy('id');
        $lines = FeeStructure::query()->where('class_id', $student->class_id)->whereIn('fee_head_id', $heads->keys())->get()
            ->filter(fn ($row) => (float) $row->amount > 0)
            ->sortBy(fn ($row) => [array_search($heads[$row->fee_head_id]->frequency, ['once', 'yearly', 'monthly'], true), $heads[$row->fee_head_id]->sort_order])
            ->map(fn ($row) => ['fee_head_id' => $row->fee_head_id, 'description' => $heads[$row->fee_head_id]->name, 'amount' => (float) $row->amount, 'monthly' => $heads[$row->fee_head_id]->frequency === 'monthly'])
            ->values();
        if ($lines->isEmpty()) {
            return null;
        }

        $month = today()->startOfMonth();
        $monthly = $lines->where('monthly', true);
        // This month's fee is in it, so the month's voucher run will skip this student.
        $billsMonth = $monthly->isNotEmpty() && ! FeeInvoice::query()->where('student_id', $student->id)->whereOn('month', $month)->where('status', '!=', 'cancelled')->exists();
        if (! $billsMonth) {
            $lines = $lines->where('monthly', false)->values();
            $monthly = collect();
            if ($lines->isEmpty()) {
                return null;
            }
        }

        $title = $billsMonth ? 'Admission and fee for '.$month->format('F Y') : 'Admission fee';
        $invoice = $this->createInvoice($student, $lines->map(fn ($l) => collect($l)->except('monthly')->all())->all(), $title,
            today()->addDays(7), $billsMonth ? $month : null, $userId, applyDiscount: false);

        $discount = round($monthly->sum('amount') * self::discountPercent($student) / 100, 2);
        if ($discount > 0) {
            $invoice->update(['discount' => $discount, 'discount_note' => self::discountNote($student), 'total' => round($invoice->subtotal - $discount, 2)]);
        }

        return $invoice;
    }

    /**
     * One voucher with its lines. The student's discount (own or sibling, see discountPercent) is taken off the total.
     *
     * @param  list<array{fee_head_id?: ?int, description: string, amount: float}>  $lines
     */
    public function createInvoice(Student $student, array $lines, string $title, Carbon $dueDate, ?Carbon $month = null, ?int $userId = null, bool $applyDiscount = true, ?float $discountPercent = null, ?string $discountNote = null): FeeInvoice
    {
        $subtotal = round(collect($lines)->sum('amount'), 2);
        $percent = $applyDiscount ? ($discountPercent ?? self::discountPercent($student)) : 0.0;
        $discount = round($subtotal * $percent / 100, 2);

        $invoice = FeeInvoice::create([
            'student_id' => $student->id,
            'month' => $month?->toDateString(),
            'title' => $title,
            'issue_date' => today()->toDateString(),
            'due_date' => $dueDate->toDateString(),
            'subtotal' => $subtotal,
            'discount' => $discount,
            'discount_note' => $discount > 0 ? ($discountNote ?? self::discountNote($student)) : null,
            'total' => round($subtotal - $discount, 2),
            'status' => 'unpaid',
            'created_by' => $userId,
        ]);
        $invoice->items()->createMany($lines);

        return $invoice;
    }

    /**
     * Records a payment for a student. The money goes to the oldest open vouchers first.
     * A late fee is added to an overdue voucher the first time it is paid (if set).
     *
     * @return Collection<int, FeePayment>
     */
    public function collect(Student $student, float $amount, string $method, ?string $reference, Carbon $paidOn, ?int $userId, bool $chargeLateFee = true): Collection
    {
        return $this->collectFrom([$student->id], 'this student', $amount, $method, $reference, $paidOn, $userId, $chargeLateFee);
    }

    /**
     * One payment for the whole family: it clears the oldest vouchers of all the children, under one receipt.
     *
     * @return Collection<int, FeePayment>
     */
    public function collectFamily(Family $family, float $amount, string $method, ?string $reference, Carbon $paidOn, ?int $userId, bool $chargeLateFee = true): Collection
    {
        return $this->collectFrom($family->students()->pluck('id')->all(), 'this family', $amount, $method, $reference, $paidOn, $userId, $chargeLateFee);
    }

    /**
     * @param  list<int>  $studentIds
     * @return Collection<int, FeePayment>
     */
    protected function collectFrom(array $studentIds, string $who, float $amount, string $method, ?string $reference, Carbon $paidOn, ?int $userId, bool $chargeLateFee): Collection
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be more than zero.');
        }

        return DB::transaction(function () use ($studentIds, $who, $amount, $method, $reference, $paidOn, $userId, $chargeLateFee) {
            $receipt = FeeInvoice::nextNumber('RC-', 'receipt_no', FeePayment::query());
            $left = round($amount, 2);
            $payments = collect();

            $open = FeeInvoice::query()->open()->whereIn('student_id', $studentIds)->orderBy('due_date')->orderBy('id')->lockForUpdate()->get();

            foreach ($open as $invoice) {
                if ($left <= 0) {
                    break;
                }

                if ($chargeLateFee && self::lateFee() > 0 && (float) $invoice->fine == 0.0 && $invoice->due_date->lt($paidOn)) {
                    $invoice->fine = self::lateFee();
                    $invoice->total = round((float) $invoice->total + self::lateFee(), 2);
                }

                $pay = min($left, $invoice->balance());
                if ($pay <= 0) {
                    continue;
                }

                $invoice->paid = round((float) $invoice->paid + $pay, 2);
                $invoice->refreshStatus();
                $invoice->save();
                $left = round($left - $pay, 2);

                $payments->push(FeePayment::create([
                    'receipt_no' => $receipt, 'fee_invoice_id' => $invoice->id, 'student_id' => $invoice->student_id, 'amount' => $pay,
                    'method' => $method, 'reference' => $reference, 'paid_on' => $paidOn->toDateString(), 'received_by' => $userId,
                ]));
            }

            if ($payments->isEmpty()) {
                throw new InvalidArgumentException(ucfirst($who).' has nothing to pay.');
            }
            if ($left > 0) {
                throw new InvalidArgumentException("The amount is more than {$who} owes (".money($amount - $left).'). Nothing was saved.');
            }

            return $payments;
        });
    }

    /** Money still owed by a student across all open vouchers. */
    public static function balanceOf(Student $student): float
    {
        return round((float) FeeInvoice::query()->open()->where('student_id', $student->id)->sum(DB::raw('total - paid')), 2);
    }

    /** Money still owed by all the children of a family. */
    public static function balanceOfFamily(Family $family): float
    {
        return round((float) FeeInvoice::query()->open()->whereIn('student_id', $family->students()->select('id'))->sum(DB::raw('total - paid')), 2);
    }
}
