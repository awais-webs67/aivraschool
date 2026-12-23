<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\FeeHead;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\School\FeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class FamiliesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: School, 1: Section, 2: Section, 3: Section} school, Class 1-A, Class 3-A, Class 5-A */
    protected function school(string $slug = 'greenfield'): array
    {
        $school = $this->fullSchool($slug);

        return [$school, ...$school->run(fn () => collect([1, 3, 5])->map(
            fn ($n) => SchoolClass::create(['name' => "Class {$n}", 'sort_order' => $n])->sections()->create(['name' => 'A'])
        )->all())];
    }

    protected function student(School $school, Section $section, string $name, array $attributes = []): Student
    {
        return $school->run(fn () => Student::create($attributes + [
            'name' => $name, 'class_id' => $section->class_id, 'section_id' => $section->id, 'father_name' => 'Raza Ahmed', 'father_phone' => '0300-1234567',
        ]));
    }

    public function test_children_with_the_same_phone_share_one_numbered_family(): void
    {
        [$school, $one, $three] = $this->school();
        $ali = $this->student($school, $three, 'Ali Raza');
        $sara = $this->student($school, $one, 'Sara Raza', ['father_phone' => '+92 300 1234567']);
        $omar = $this->student($school, $one, 'Omar Khan', ['father_name' => 'Imran Khan', 'father_phone' => '0321 5556666']);

        $this->assertSame($ali->family_id, $sara->family_id);
        $this->assertNotSame($ali->family_id, $omar->family_id);
        $this->assertSame(['F-0001', 'F-0002'], Family::withoutGlobalScopes()->orderBy('id')->pluck('code')->all());

        $this->actingAsRole($school);
        $this->get($this->portal('families'))->assertOk()->assertSee('F-0001')->assertSee('Raza Ahmed')->assertSee('2 children')->assertSee('Imran Khan');
        $this->get($this->portal('families?size=2'))->assertSee('Raza Ahmed')->assertDontSee('Imran Khan');
        $this->get($this->portal('families?q=Omar'))->assertSee('Imran Khan')->assertDontSee('Raza Ahmed');
        $this->get($this->portal('families/export'))->assertOk()->assertDownload();

        // Eldest (highest class) first, on the family page and in the student profile.
        $this->get($this->portal('families/'.$ali->family_id))->assertOk()->assertSeeInOrder(['Ali Raza', 'Eldest', 'Sara Raza', '2nd child']);
        $this->get($this->portal('students/'.$sara->id))->assertSee('F-0001')->assertSee('Ali Raza');
        $this->get($this->portal('students?q=F-0002'))->assertSee('Omar Khan')->assertDontSee('Sara Raza');
    }

    public function test_admitting_a_child_from_the_family_page_joins_it_even_with_another_phone(): void
    {
        [$school, $one, $three] = $this->school();
        $ali = $this->student($school, $three, 'Ali Raza');
        $this->actingAsRole($school);

        $this->get($this->portal('students/create?family='.$ali->family_id))->assertOk()->assertSee('Joins family')->assertSee('Raza Ahmed');
        $this->post($this->portal('students'), [
            'name' => 'Hina Raza', 'section_id' => $one->id, 'father_phone' => '0333 0000000', 'family_id' => $ali->family_id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($ali->family_id, Student::withoutGlobalScopes()->where('name', 'Hina Raza')->value('family_id'));
    }

    public function test_editing_parent_details_updates_every_child(): void
    {
        [$school, $one, $three] = $this->school();
        $ali = $this->student($school, $three, 'Ali Raza');
        $sara = $this->student($school, $one, 'Sara Raza');
        $this->actingAsRole($school);

        $this->put($this->portal('families/'.$ali->family_id), ['code' => 'f-77', 'father_name' => 'Raza Ahmed Khan', 'father_phone' => '0300-1234567', 'address' => 'House 5'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('F-77', Family::withoutGlobalScopes()->find($ali->family_id)->code);
        $this->assertSame('Raza Ahmed Khan', $sara->fresh()->father_name);
        $this->assertSame('House 5', $ali->fresh()->address);

        // A change on one child's form is shared too.
        $this->put($this->portal('students/'.$ali->id), [
            'name' => 'Ali Raza', 'section_id' => $three->id, 'status' => 'active', 'admission_no' => $ali->admission_no,
            'father_name' => 'Raza Ahmed Khan', 'father_phone' => '0300-1234567', 'mother_name' => 'Sana Raza',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Sana Raza', $sara->fresh()->mother_name);
        $this->assertSame('Sana Raza', Family::withoutGlobalScopes()->find($ali->family_id)->mother_name);
    }

    public function test_link_separate_and_merge_families_with_parent_logins_following(): void
    {
        [$school, $one, $three, $five] = $this->school();
        $ali = $this->student($school, $three, 'Ali Raza');
        $sara = $this->student($school, $one, 'Sara Raza');
        $cousin = $this->student($school, $five, 'Bilal Raza', ['father_name' => 'Uncle', 'father_phone' => '0345 1112222']);
        $twin = $this->student($school, $one, 'Zara Raza', ['father_phone' => '0300 9990000']); // admitted with mother's number
        $this->actingAsRole($school);

        $this->post($this->portal('families/'.$ali->family_id.'/parent-login'), ['name' => 'Raza Ahmed', 'phone' => '0300-1234567', 'password' => 'secret12'])->assertSessionHasNoErrors();
        $parent = User::withoutGlobalScopes()->where('role', 'parent')->firstOrFail();
        $this->assertEqualsCanonicalizing([$ali->id, $sara->id], $parent->children()->withoutGlobalScopes()->pluck('students.id')->all());

        // The cousin is put in the family by admission no.: parent details follow, the parent login sees them.
        $this->post($this->portal('families/'.$ali->family_id.'/students'), ['admission_no' => 'nope'])->assertSessionHasErrors('admission_no');
        $this->post($this->portal('families/'.$ali->family_id.'/students'), ['admission_no' => $cousin->admission_no])->assertSessionHas('success');
        $this->assertSame('Raza Ahmed', $cousin->fresh()->father_name);
        $this->assertContains($cousin->id, $parent->children()->withoutGlobalScopes()->pluck('students.id')->all());
        $this->assertFalse(Family::withoutGlobalScopes()->where('code', 'F-0002')->exists(), 'The cousin\'s empty family is removed.');

        // ...and taken out again into a family of their own; the parent login stops seeing them.
        $this->post($this->portal('families/'.$ali->family_id.'/students/'.$cousin->id.'/separate'))->assertSessionHas('success');
        $this->assertNotSame($ali->family_id, $cousin->fresh()->family_id);
        $this->assertNotContains($cousin->id, $parent->fresh()->children()->withoutGlobalScopes()->pluck('students.id')->all());

        // Same family under two numbers: merge.
        $twinFamily = Family::withoutGlobalScopes()->find($twin->family_id);
        $this->post($this->portal('families/'.$ali->family_id.'/merge'), ['code' => Family::withoutGlobalScopes()->find($ali->family_id)->code])->assertSessionHasErrors('code');
        $this->post($this->portal('families/'.$ali->family_id.'/merge'), ['code' => strtolower($twinFamily->code)])->assertSessionHas('success');
        $this->assertSame($ali->family_id, $twin->fresh()->family_id);
        $this->assertNull(Family::withoutGlobalScopes()->find($twinFamily->id));
        $this->assertContains($twin->id, $parent->children()->withoutGlobalScopes()->pluck('students.id')->all());

        // A new child of the family is seen by the parent login straight away.
        $baby = $this->student($school, $one, 'Baby Raza');
        $this->assertContains($baby->id, $parent->children()->withoutGlobalScopes()->pluck('students.id')->all());
    }

    public function test_sibling_discount_is_taken_off_monthly_vouchers_eldest_pays_full(): void
    {
        [$school, $one, $three, $five] = $this->school();
        $tuition = $school->run(function () use ($one, $three, $five) {
            $head = FeeHead::create(['name' => 'Tuition fee', 'frequency' => 'monthly']);
            foreach ([$one, $three, $five] as $section) {
                FeeStructure::create(['class_id' => $section->class_id, 'fee_head_id' => $head->id, 'amount' => 1000]);
            }

            return $head;
        });
        $youngest = $this->student($school, $one, 'Youngest');
        $eldest = $this->student($school, $five, 'Eldest');
        $middle = $this->student($school, $three, 'Middle', ['fee_discount' => 50]); // scholarship beats the sibling discount
        $only = $this->student($school, $three, 'Only child', ['father_phone' => '0321 0000000']);
        $this->actingAsRole($school, 'accountant');

        $this->get($this->portal('fees/setup'))->assertOk()->assertSee('Sibling discount');
        $this->put($this->portal('fees/setup'), ['due_day' => 10, 'sibling_2' => 10, 'sibling_3' => 20])->assertSessionHasNoErrors();
        $this->post($this->portal('fees/generate'), ['month' => today()->format('Y-m'), 'due_date' => today()->addDays(5)->toDateString(), 'heads' => [$tuition->id]])->assertSessionHas('success');

        $totals = FeeInvoice::withoutGlobalScopes()->pluck('total', 'student_id')->map(fn ($t) => (float) $t);
        $this->assertSame(1000.0, $totals[$eldest->id]);
        $this->assertSame(500.0, $totals[$middle->id]);
        $this->assertSame(800.0, $totals[$youngest->id]);
        $this->assertSame(1000.0, $totals[$only->id]);

        $this->get($this->portal('families/'.$eldest->family_id))->assertSee('20% sibling discount')->assertSee('50% discount');
    }

    public function test_one_family_payment_clears_all_children_with_one_receipt(): void
    {
        [$school, $one, $three] = $this->school();
        $ali = $this->student($school, $three, 'Ali Raza');
        $sara = $this->student($school, $one, 'Sara Raza');
        $school->run(function () use ($ali, $sara) {
            $fees = app(FeeService::class);
            $fees->createInvoice($sara, [['description' => 'Tuition fee', 'amount' => 2000]], 'Fee for last month', today()->subMonth(), today()->subMonth()->startOfMonth());
            $fees->createInvoice($ali, [['description' => 'Tuition fee', 'amount' => 3000]], 'Fee for this month', today()->addDays(5), today()->startOfMonth());
        });
        $this->actingAsRole($school, 'accountant');

        $this->get($this->portal('families/'.$ali->family_id))->assertOk()->assertSee('Receive family payment')->assertSee('5,000');
        $this->get($this->portal('fees/families/print?family='.$ali->family_id))->assertOk()->assertSee('Family fee voucher')->assertSee('F-0001')->assertSee('Ali Raza')->assertSee('Sara Raza');
        $this->get($this->portal('fees/families/print?month='.today()->format('Y-m')))->assertOk()->assertSee('F-0001');
        $this->get($this->portal('fees/collect?q=f-0001'))->assertRedirect($this->portal('families/'.$ali->family_id).'#fees');

        $this->post($this->portal('fees/families/'.$ali->family_id.'/collect'), ['amount' => 9000, 'method' => 'cash', 'paid_on' => today()->toDateString()])->assertSessionHasErrors('amount');
        $this->post($this->portal('fees/families/'.$ali->family_id.'/collect'), ['amount' => 3500, 'method' => 'cash', 'paid_on' => today()->toDateString()])->assertSessionHas('receipt');

        // Oldest voucher (Sara's) is cleared first, the rest goes to Ali's.
        $this->assertSame('paid', FeeInvoice::withoutGlobalScopes()->where('student_id', $sara->id)->value('status'));
        $this->assertEquals(1500, FeeInvoice::withoutGlobalScopes()->where('student_id', $ali->id)->value('paid'));
        $receipt = FeePayment::withoutGlobalScopes()->value('receipt_no');
        $this->assertSame(1, FeePayment::withoutGlobalScopes()->distinct()->count('receipt_no'));
        $this->get($this->portal('fees/receipts/'.$receipt))->assertOk()->assertSee('F-0001')->assertSee('Ali Raza')->assertSee('Sara Raza')->assertSee('1,500');
    }

    public function test_import_groups_children_by_family_no(): void
    {
        [$school] = $this->school();
        $this->actingAsRole($school);
        $csv = implode("\n", [
            implode(',', Student::IMPORT_COLUMNS),
            ',Ali,male,,Class 3,A,,Raza,03001111111,,,,,,,,FAM-9',
            ',Sara,female,,Class 1,A,,Raza,03002222222,,,,,,,,fam-9',
            ',Omar,male,,Class 1,A,,Khan,03003333333,,,,,,,,',
        ]);

        $this->post($this->portal('students/import'), ['file' => UploadedFile::fake()->createWithContent('students.csv', $csv)])->assertSessionHasNoErrors();

        $families = Student::withoutGlobalScopes()->with(['family' => fn ($q) => $q->withoutGlobalScopes()])->get()->pluck('family.code', 'name');
        $this->assertSame('FAM-9', $families['Ali']);
        $this->assertSame('FAM-9', $families['Sara']);
        $this->assertStringStartsWith('F-', $families['Omar']);
    }

    public function test_families_are_for_the_office_and_schools_stay_apart(): void
    {
        [$school, $one] = $this->school();
        $ali = $this->student($school, $one, 'Ali Raza');
        [$other, $otherSection] = $this->school('riverside');
        $theirs = $this->student($other, $otherSection, 'Hamza');

        // Families are office work: teachers don't see them.
        $this->actingAsRole($school, 'teacher');
        $this->get($this->portal('families'))->assertForbidden();

        // A fees admin sees families and their dues, but can't change them.
        $this->actingAsAdmin($school, ['fees']);
        $this->get($this->portal('families'))->assertOk()->assertSee('Raza Ahmed')->assertSee('Families with fees due');
        $this->get($this->portal('families/'.$ali->family_id))->assertOk()->assertSee('Receive family payment')->assertDontSee('Admit a child');
        $this->get($this->portal('families/'.$ali->family_id.'/edit'))->assertForbidden();
        $this->post($this->portal('families/'.$ali->family_id.'/merge'), ['code' => 'F-0001'])->assertForbidden();

        $this->actingAsRole($school);
        $this->get($this->portal('families/'.$theirs->family_id))->assertNotFound();
        $this->assertSame('F-0001', Family::withoutGlobalScopes()->find($theirs->family_id)->code, 'Each school numbers its own families.');
    }
}
