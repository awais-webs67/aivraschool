<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\FeeHead;
use App\Models\FeeInvoice;
use App\Models\FeeStructure;
use App\Models\Homework;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\School\FeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** The three fixes from the evaluation: who teaches what, subjects of each class, the admission voucher. */
class TeachingAndSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_subject_teacher_works_only_on_their_subjects_without_a_timetable(): void
    {
        $school = $this->fullSchool();
        $school->putSettings(['features' => ['exams']]); // no timetable
        [$section, $maths, $english, $ali, $classTeacher] = $school->run(function () {
            $class = SchoolClass::create(['name' => 'Class 6']);
            $section = $class->sections()->create(['name' => 'A']);
            $maths = Subject::create(['name' => 'Mathematics']);
            $english = Subject::create(['name' => 'English']);
            $class->subjects()->attach([$maths->id, $english->id]);
            $ali = Student::create(['name' => 'Ali', 'class_id' => $class->id, 'section_id' => $section->id, 'father_phone' => '03001112222']);

            return [$section, $maths, $english, $ali, Staff::create(['name' => 'Ayesha'])];
        });

        // The principal: class teacher and the Maths teacher of 6-A, on one page
        $this->actingAsRole($school, 'principal');
        $teacher = $school->run(fn () => User::create(['name' => 'Imran', 'email' => 'imran@greenfield.test', 'password' => 'secret-pass-1', 'role' => 'teacher']));
        $imran = $school->run(fn () => Staff::create(['name' => 'Imran', 'user_id' => $teacher->id]));
        $this->get($this->portal('staff/teaching'))->assertOk()->assertSee('Class 6 – A')->assertSee('Mathematics');
        $this->put($this->portal("staff/teaching/{$section->id}"), [
            'class_teacher_id' => $classTeacher->id,
            'teacher' => [$maths->id => $imran->id, $english->id => ''],
        ])->assertSessionHas('success');
        $this->assertSame(1, TeachingAssignment::withoutGlobalScopes()->count());
        $this->get($this->portal("staff/{$imran->id}"))->assertSee('Class 6 – A')->assertSee('Mathematics');

        // Imran: sees 6-A, with Maths only; the class teacher takes attendance
        $this->actingAs($teacher, 'school');
        $this->get($this->portal('dashboard'))->assertOk()->assertSee('Class 6 – A')->assertDontSee('Take attendance');
        $this->get($this->portal("attendance/sections/{$section->id}"))->assertForbidden();

        $exam = $school->run(function () use ($section, $maths, $english) {
            $exam = Exam::create(['name' => 'Mid Term']);
            ExamSubject::create(['exam_id' => $exam->id, 'class_id' => $section->class_id, 'subject_id' => $maths->id, 'max_marks' => 100, 'pass_marks' => 33]);
            ExamSubject::create(['exam_id' => $exam->id, 'class_id' => $section->class_id, 'subject_id' => $english->id, 'max_marks' => 100, 'pass_marks' => 33]);

            return $exam;
        });
        [$pm, $pe] = [ExamSubject::withoutGlobalScopes()->where('subject_id', $maths->id)->first(), ExamSubject::withoutGlobalScopes()->where('subject_id', $english->id)->first()];
        $this->get($this->portal("exams/{$exam->id}"))->assertOk()->assertSee('Mathematics')->assertDontSee('English');
        $this->put($this->portal("exams/{$exam->id}/papers/{$pm->id}/sections/{$section->id}"), ['marks' => [$ali->id => 70]])->assertRedirect();
        $this->put($this->portal("exams/{$exam->id}/papers/{$pe->id}/sections/{$section->id}"), ['marks' => [$ali->id => 70]])->assertForbidden();

        $diary = ['section_id' => $section->id, 'date' => today()->toDateString(), 'title' => 'Exercise 4.2'];
        $this->post($this->portal('homework'), $diary + ['subject_id' => $english->id])->assertSessionHasErrors('subject_id');
        $this->post($this->portal('homework'), $diary)->assertSessionHasErrors('subject_id');
        $this->post($this->portal('homework'), $diary + ['subject_id' => $maths->id])->assertSessionHasNoErrors();
        $this->assertSame(1, Homework::withoutGlobalScopes()->count());
    }

    public function test_common_subjects_are_linked_to_classes_by_level_and_the_grid_saves(): void
    {
        $school = $this->fullSchool();
        [$nursery, $two, $nine, $custom, $art] = $school->run(function () {
            $art = Subject::create(['name' => 'Art & Drawing']);
            $custom = SchoolClass::create(['name' => 'Class 7']);
            $custom->subjects()->attach($art->id); // already set: left alone

            return [SchoolClass::create(['name' => 'Nursery']), SchoolClass::create(['name' => 'Class 2']), SchoolClass::create(['name' => 'Class 9']), $custom, $art];
        });
        $this->actingAsRole($school, 'principal');

        $this->post($this->portal('setup/subjects/standard'))->assertSessionHas('success');
        $names = fn (SchoolClass $c) => $school->run(fn () => $c->fresh()->subjects->pluck('name')->all());
        $this->assertContains('Physics', $names($nine));
        $this->assertNotContains('Physics', $names($two));
        $this->assertContains('Islamiyat', $names($two));
        $this->assertNotContains('Islamiyat', $names($nursery));
        $this->assertSame(['Art & Drawing'], $names($custom));
        $this->assertSame(1, $school->run(fn () => Subject::where('name', 'Art & Drawing')->count()));

        // The grid: Class 9 drops Biology, Class 7 gets English
        $this->get($this->portal('setup/subjects'))->assertOk()->assertSee('Subjects of each class');
        $grid = $school->run(fn () => SchoolClass::with('subjects')->get()->mapWithKeys(fn ($c) => [$c->id => $c->subjects->pluck('id')->all()])->all());
        $biology = $school->run(fn () => Subject::where('name', 'Biology')->value('id'));
        $englishId = $school->run(fn () => Subject::where('name', 'English')->value('id'));
        $grid[$nine->id] = array_values(array_diff($grid[$nine->id], [$biology]));
        $grid[$custom->id][] = $englishId;
        $this->put($this->portal('setup/subjects/grid'), ['grid' => $grid])->assertSessionHas('success');
        $this->assertNotContains('Biology', $names($nine));
        $this->assertSame(['Art & Drawing', 'English'], $names($custom));
    }

    public function test_admission_makes_the_first_voucher_with_discount_on_monthly_fees_only(): void
    {
        $school = $this->fullSchool();
        [$section, $admission, $tuition, $transport] = $school->run(function () {
            $class = SchoolClass::create(['name' => 'Class 1']);
            $section = $class->sections()->create(['name' => 'A']);
            $admission = FeeHead::create(['name' => 'Admission fee', 'frequency' => 'once']);
            $tuition = FeeHead::create(['name' => 'Tuition fee', 'frequency' => 'monthly']);
            $transport = FeeHead::create(['name' => 'Transport fee', 'frequency' => 'monthly']);
            foreach ([[$admission, 5000], [$tuition, 3000], [$transport, 1500]] as [$head, $amount]) {
                FeeStructure::create(['class_id' => $class->id, 'fee_head_id' => $head->id, 'amount' => $amount]);
            }

            return [$section, $admission, $tuition, $transport];
        });
        $this->actingAsRole($school, 'accountant', ['permissions' => ['fees', 'students', 'admissions']]);

        $this->get($this->portal('students/create'))->assertOk()->assertSee('First fee voucher')->assertSee('Transport fee');
        $this->post($this->portal('students'), [
            'name' => 'Ali Raza', 'section_id' => $section->id, 'father_phone' => '03001112222', 'fee_discount' => 50,
            'first_voucher' => 1, 'voucher_heads' => [$admission->id, $tuition->id],
        ])->assertRedirect()->assertSessionHas('success');

        $invoice = FeeInvoice::withoutGlobalScopes()->sole();
        $this->assertEquals(8000, $invoice->subtotal);
        $this->assertEquals(1500, $invoice->discount); // 50% of tuition, none off the admission fee
        $this->assertEquals(6500, $invoice->total);
        $this->assertTrue(today()->startOfMonth()->isSameDay($invoice->month));

        // This month's run skips them: their fee for the month is already on that voucher
        $result = $school->run(fn () => app(FeeService::class)->generateMonth(Student::all(), Carbon::today(), today()->addDays(5), [$tuition->id]));
        $this->assertSame(0, $result['created']);

        // Someone without the fees module can't make a voucher
        $this->actingAsRole($school, 'receptionist');
        $this->get($this->portal('students/create'))->assertDontSee('First fee voucher');
        $this->post($this->portal('students'), ['name' => 'Sara', 'section_id' => $section->id, 'father_phone' => '03009998888', 'first_voucher' => 1, 'voucher_heads' => [$admission->id]]);
        $this->assertSame(1, FeeInvoice::withoutGlobalScopes()->count());
    }
}
