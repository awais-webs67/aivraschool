<?php

namespace App\Http\Controllers\School\People;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\School\FeeService;
use App\Support\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Families: brothers and sisters under one family number, with their parents, fee dues and parent login.
 */
class FamilyController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $fees = $request->user('school')->allows('fees.manage');

        $multi = Family::query()->withChildren(2);

        return view('school.families.index', [
            'families' => $this->filtered($filters, $fees)
                ->with(['activeStudents' => fn ($q) => $q->with('schoolClass', 'section')->orderBy('name')])
                ->paginate(30)->withQueryString(),
            'filters' => $filters,
            'fees' => $fees,
            'groups' => Section::grouped(),
            'counts' => [
                'families' => Family::query()->withChildren()->count(),
                'multi' => (clone $multi)->count(),
                'siblings' => Student::query()->active()->whereIn('family_id', (clone $multi)->select('id'))->count(),
                'owing' => $fees ? Family::query()->whereIn('id', $this->owingFamilyIds())->count() : null,
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $fees = $request->user('school')->allows('fees.manage');
        $families = $this->filtered($this->filters($request), $fees)->with(['activeStudents' => fn ($q) => $q->with('schoolClass', 'section')->orderBy('name')]);

        return response()->streamDownload(function () use ($families, $fees) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Family no.', 'Father', 'Phone', 'Mother', 'Guardian', 'Address', 'Children', 'Names and classes', ...($fees ? ['Fees due'] : [])]);
            $families->each(fn (Family $f) => fputcsv($out, [
                $f->code, $f->father_name, $f->mainPhone(), $f->mother_name, $f->guardian_name, collect([$f->address, $f->city])->filter()->join(', '),
                $f->active_students_count, $f->activeStudents->map(fn ($s) => $s->name.' ('.$s->classLabel().')')->join('; '),
                ...($fees ? [round((float) $f->owed, 2)] : []),
            ]));
            fclose($out);
        }, 'families-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function show(Request $request, Family $family): View
    {
        $user = $request->user('school');
        $fees = $user->allows('fees.manage');
        $children = $family->childrenByAge()->get();
        $ids = $family->students()->pluck('id');

        return view('school.families.show', [
            'family' => $family,
            'children' => $children,
            'former' => $family->students()->where('status', '!=', 'active')->with('schoolClass', 'section')->orderBy('name')->get(),
            'canManage' => $user->allows('students.manage'),
            'fees' => $fees,
            'balances' => $fees ? FeeInvoice::query()->open()->whereIn('student_id', $ids)->groupBy('student_id')
                ->selectRaw('student_id, sum(total - paid) as owed')->pluck('owed', 'student_id')->map(fn ($v) => round((float) $v, 2)) : collect(),
            'discounts' => $fees ? FeeService::siblingDiscounts($children) : [],
            'rates' => FeeService::siblingRates(),
            'lateFee' => FeeService::lateFee(),
            'receipts' => $fees ? FeePayment::query()->whereIn('student_id', $ids)->latest('paid_on')->latest('id')->limit(30)->get()->groupBy('receipt_no')->take(8) : collect(),
            'parents' => User::query()->where('role', 'parent')->whereHas('children', fn ($q) => $q->whereIn('students.id', $ids))->get(),
            'lookalikes' => $user->allows('students.manage') ? $family->lookalikes() : collect(),
        ]);
    }

    public function edit(Family $family): View
    {
        return view('school.families.edit', ['family' => $family]);
    }

    /** Parent details are shared: saving them here updates every child's record too. */
    public function update(Request $request, Family $family): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\/]+$/', Rule::unique('families')->where('school_id', current_school()->id)->ignore($family)],
            'father_name' => ['nullable', 'string', 'max:120'],
            'father_phone' => ['nullable', 'string', 'max:30'],
            'father_national_id' => ['nullable', 'string', 'max:40'],
            'father_occupation' => ['nullable', 'string', 'max:80'],
            'mother_name' => ['nullable', 'string', 'max:120'],
            'mother_phone' => ['nullable', 'string', 'max:30'],
            'guardian_name' => ['nullable', 'string', 'max:120'],
            'guardian_relation' => ['nullable', 'string', 'max:40'],
            'guardian_phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['code.regex' => 'Use only letters, numbers and dashes.']);

        DB::transaction(function () use ($family, $data) {
            $family->update(['code' => strtoupper($data['code'])] + $data);
            $family->syncChildren();
        });
        Activity::log('family.updated', "Updated family {$family->code} ({$family->headName()})", $family);

        return redirect()->route('school.families.show', $family)->with('success', 'Saved. Every child\'s record now has these details.');
    }

    /** Puts a student who is already at the school into this family (e.g. a cousin under the same guardian). */
    public function addStudent(Request $request, Family $family): RedirectResponse
    {
        $data = $request->validate(['admission_no' => ['required', 'string', 'max:30']], [], ['admission_no' => 'admission no.']);
        $student = Student::query()->where('admission_no', trim($data['admission_no']))->first();

        if (! $student) {
            return back()->withErrors(['admission_no' => 'No student has admission no. '.$data['admission_no'].'.'])->withInput();
        }
        if ($student->family_id === $family->id) {
            return back()->withErrors(['admission_no' => "{$student->name} is already in this family."])->withInput();
        }

        DB::transaction(fn () => $this->moveStudent($student, $family));
        Activity::log('family.student_added', "Added {$student->name} ({$student->admission_no}) to family {$family->code}", $family);

        return back()->with('success', "{$student->name} is now in family {$family->code}.");
    }

    /** Takes a child out of the family into a family of their own (e.g. linked by mistake). */
    public function separate(Family $family, Student $student): RedirectResponse
    {
        abort_unless($student->family_id === $family->id, 404);

        if ($family->students()->count() === 1) {
            return back()->with('error', "{$student->name} is the only child in this family.");
        }

        $new = DB::transaction(function () use ($student) {
            $new = Family::startFor($student);
            $this->moveStudent($student, $new, keepDetails: true);

            return $new;
        });
        Activity::log('family.student_separated', "Moved {$student->name} from family {$family->code} to new family {$new->code}", $new);

        return back()->with('success', "{$student->name} now has a family of their own ({$new->code}).");
    }

    /** Joins two records of the same family (e.g. children admitted with different phone numbers). */
    public function merge(Request $request, Family $family): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => 'family no.']);
        $other = Family::query()->where('code', strtoupper(trim($data['code'])))->first();

        if (! $other || $other->is($family)) {
            return back()->withErrors(['code' => $other ? 'That is this family.' : 'No family has number '.$data['code'].'.'])->withInput();
        }

        $moved = $family->absorb($other);
        Activity::log('family.merged', "Merged family {$other->code} into {$family->code} ({$moved} children)", $family);

        return back()->with('success', "Family {$other->code} joined this family. {$moved} ".str('child')->plural($moved).' moved.');
    }

    /**
     * Moves a student into another family: parent details follow the new family, parent logins of the
     * old family stop seeing the child, those of the new family start seeing them.
     */
    protected function moveStudent(Student $student, Family $to, bool $keepDetails = false): void
    {
        $from = $student->family;
        $student->update(['family_id' => $to->id] + ($keepDetails ? [] : $to->only(Family::PARENT_FIELDS)));

        if ($from) {
            $stillThere = $from->students()->pluck('id');
            User::query()->where('role', 'parent')->whereHas('children', fn ($q) => $q->whereIn('students.id', $stillThere))->get()
                ->each(fn (User $parent) => $parent->children()->detach($student->id));

            if ($stillThere->isEmpty()) {
                $from->delete();
            }
        }

        $to->syncParentLogins();
    }

    protected function filters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'size' => ['nullable', Rule::in(['1', '2', '3', '4'])],
            'section_id' => ['nullable', 'integer'],
            'dues' => ['nullable', 'boolean'],
            'status' => ['nullable', Rule::in(['active', 'all'])],
            'sort' => ['nullable', Rule::in(['code', 'children', 'dues'])],
        ]);
    }

    protected function filtered(array $filters, bool $fees): Builder
    {
        $sort = $filters['sort'] ?? 'code';

        return Family::query()->select('families.*')
            ->withCount('activeStudents')
            ->when($fees, fn ($q) => $q->addSelect(['owed' => FeeInvoice::query()->open()->selectRaw('coalesce(sum(total - paid), 0)')
                ->whereIn('student_id', Student::query()->select('students.id')->whereColumn('students.family_id', 'families.id'))]))
            ->when(($filters['status'] ?? 'active') === 'active', fn ($q) => $q->withChildren())
            ->when($filters['size'] ?? null, fn ($q, $size) => $size === '4' ? $q->has('activeStudents', '>=', 4) : $q->has('activeStudents', '=', (int) $size))
            ->when($filters['section_id'] ?? null, fn ($q, $id) => $q->whereHas('activeStudents', fn ($s) => $s->where('section_id', $id)))
            ->when($fees && ($filters['dues'] ?? false), fn ($q) => $q->whereIn('families.id', $this->owingFamilyIds()))
            ->when($filters['q'] ?? null, function ($q, $term) {
                $digits = preg_replace('/\D/', '', $term);

                $q->where(fn ($q) => $q->where('code', 'like', "%{$term}%")
                    ->orWhere('father_name', 'like', "%{$term}%")->orWhere('mother_name', 'like', "%{$term}%")
                    ->orWhere('guardian_name', 'like', "%{$term}%")->orWhere('father_national_id', 'like', "%{$term}%")
                    ->when(strlen($digits) >= 4, fn ($q) => $q->orWhere('phone_key', 'like', "%{$digits}%")
                        ->orWhere('mother_phone', 'like', "%{$term}%")->orWhere('guardian_phone', 'like', "%{$term}%"))
                    ->orWhereHas('students', fn ($s) => $s->where('name', 'like', "%{$term}%")->orWhere('admission_no', $term)));
            })
            ->when($sort === 'children', fn ($q) => $q->orderByDesc('active_students_count'))
            ->when($sort === 'dues' && $fees, fn ($q) => $q->orderByDesc('owed'))
            ->orderBy('code');
    }

    /** Ids of families with at least one unpaid voucher. */
    protected function owingFamilyIds()
    {
        return Student::query()->select('family_id')->whereIn('id', FeeInvoice::query()->open()->select('student_id'));
    }
}
