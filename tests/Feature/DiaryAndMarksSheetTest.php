<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamSubject;
use App\Models\Homework;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One page per class: the day's diary for every subject, and an exam's marks for every subject. */
class DiaryAndMarksSheetTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: School, 1: Section, 2: Subject, 3: Subject, 4: Subject} */
    protected function classFive(): array
    {
        $school = $this->fullSchool();

        return [$school, ...$school->run(function () {
            $class = SchoolClass::create(['name' => 'Class 5']);
            $section = $class->sections()->create(['name' => 'A']);
            $subjects = collect(['English', 'Mathematics', 'Urdu'])->map(fn ($n) => Subject::create(['name' => $n]));
            $class->subjects()->attach($subjects->pluck('id'));
            Subject::create(['name' => 'Physics']); // not studied in Class 5

            return [$section, ...$subjects->all()];
        })];
    }

    public function test_class_teacher_writes_the_whole_day_on_one_sheet(): void
    {
        [$school, $section, $english, $maths, $urdu] = $this->classFive();
        $this->actingAsTeacherOf($school, $section);
        $today = today()->toDateString();

        $this->get($this->portal("homework/sheet?section={$section->id}"))->assertOk()
            ->assertSee('Mathematics')->assertSee('Urdu')->assertSee('General')->assertDontSee('Physics');

        $this->put($this->portal('homework/sheet'), ['section_id' => $section->id, 'date' => $today, 'line' => [
            $english->id => 'Learn the poem', $maths->id => 'Exercise 4.2, Q1-5', $urdu->id => '', 0 => 'Bring colours tomorrow',
        ]])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(3, Homework::withoutGlobalScopes()->count());
        $this->assertSame('Bring colours tomorrow', Homework::withoutGlobalScopes()->whereNull('subject_id')->value('title'));

        // Open again: lines are filled in; change one, clear one: no duplicates
        $this->get($this->portal("homework/sheet?section={$section->id}"))->assertSee('Exercise 4.2, Q1-5');
        $this->put($this->portal('homework/sheet'), ['section_id' => $section->id, 'date' => $today, 'line' => [
            $english->id => '', $maths->id => 'Exercise 4.3', 0 => 'Bring colours tomorrow',
        ]]);
        $this->assertSame(['Bring colours tomorrow', 'Exercise 4.3'], Homework::withoutGlobalScopes()->orderBy('title')->pluck('title')->all());
    }

    public function test_subject_teacher_gets_only_their_lines_and_no_other_class(): void
    {
        [$school, $section, $english, $maths] = $this->classFive();
        $teacher = $this->actingAsRole($school, 'teacher');
        $other = $school->run(function () use ($teacher, $section, $maths) {
            $staff = Staff::create(['name' => 'Imran', 'user_id' => $teacher->id]);
            TeachingAssignment::create(['staff_id' => $staff->id, 'section_id' => $section->id, 'subject_id' => $maths->id]);

            return SchoolClass::create(['name' => 'Class 6'])->sections()->create(['name' => 'A']);
        });

        $this->get($this->portal("homework/sheet?section={$section->id}"))->assertOk()->assertSee('Mathematics')->assertDontSee('English')->assertDontSee('Note to all parents');
        $this->put($this->portal('homework/sheet'), ['section_id' => $section->id, 'date' => today()->toDateString(), 'line' => [
            $maths->id => 'Exercise 1', $english->id => 'Sneaked in', 0 => 'Sneaked in too',
        ]]);
        $this->assertSame(['Exercise 1'], Homework::withoutGlobalScopes()->pluck('title')->all());
        $this->put($this->portal('homework/sheet'), ['section_id' => $other->id, 'date' => today()->toDateString(), 'line' => [$maths->id => 'x']])->assertForbidden();
    }

    public function test_marks_sheet_saves_every_subject_with_absent_and_checks_maximums(): void
    {
        [$school, $section, $english, $maths, $urdu] = $this->classFive();
        [$exam, $pe, $pm, $pu, $ali, $sara] = $school->run(function () use ($section, $english, $maths, $urdu) {
            $exam = Exam::create(['name' => 'Mid Term']);
            $paper = fn ($s, $max) => ExamSubject::create(['exam_id' => $exam->id, 'class_id' => $section->class_id, 'subject_id' => $s->id, 'max_marks' => $max, 'pass_marks' => 33]);
            $kid = fn ($n, $r) => Student::create(['name' => $n, 'roll_no' => $r, 'class_id' => $section->class_id, 'section_id' => $section->id, 'father_phone' => '0300111222'.$r]);

            return [$exam, $paper($english, 100), $paper($maths, 50), $paper($urdu, 100), $kid('Ali', 1), $kid('Sara', 2)];
        });
        $this->actingAsTeacherOf($school, $section);

        $this->get($this->portal("exams/{$exam->id}"))->assertSee('Marks sheet');
        $this->get($this->portal("exams/{$exam->id}/sections/{$section->id}/marks"))->assertOk()->assertSee('Ali')->assertSee('Mathematics')->assertSee('/ 250');

        // One bad box: nothing is saved
        $this->put($this->portal("exams/{$exam->id}/sections/{$section->id}/marks"), ['cell' => [
            $pe->id => [$ali->id => '88', $sara->id => '91'], $pm->id => [$ali->id => '60', $sara->id => '45'],
        ]])->assertSessionHasErrors(["cell.{$pm->id}.{$ali->id}", 'sheet']);
        $this->assertSame(0, ExamMark::withoutGlobalScopes()->count());

        $this->put($this->portal("exams/{$exam->id}/sections/{$section->id}/marks"), ['cell' => [
            $pe->id => [$ali->id => '88', $sara->id => '91.5'], $pm->id => [$ali->id => '47', $sara->id => 'a'], $pu->id => [$ali->id => '', $sara->id => '70'],
        ]])->assertRedirect()->assertSessionHas('success');
        $marks = ExamMark::withoutGlobalScopes()->get()->keyBy(fn ($m) => $m->exam_subject_id.'-'.$m->student_id);
        $this->assertCount(5, $marks);
        $this->assertEquals(91.5, $marks["{$pe->id}-{$sara->id}"]->marks);
        $this->assertTrue($marks["{$pm->id}-{$sara->id}"]->is_absent);
        $this->assertFalse(isset($marks["{$pu->id}-{$ali->id}"]));
        $this->get($this->portal("exams/{$exam->id}/sections/{$section->id}/marks"))->assertSee('value="91.5"', false)->assertSee('value="A"', false);

        // Clearing a box removes the mark; locked exams can't be changed
        $this->put($this->portal("exams/{$exam->id}/sections/{$section->id}/marks"), ['cell' => [$pe->id => [$ali->id => '', $sara->id => '91.5'], $pm->id => [$ali->id => '47', $sara->id => 'A'], $pu->id => [$sara->id => '70']]]);
        $this->assertSame(4, ExamMark::withoutGlobalScopes()->count());
        $school->run(fn () => $exam->update(['is_locked' => true]));
        $this->put($this->portal("exams/{$exam->id}/sections/{$section->id}/marks"), ['cell' => [$pe->id => [$ali->id => '10']]])->assertForbidden();
    }

    public function test_marks_sheet_shows_a_subject_teacher_only_their_papers(): void
    {
        [$school, $section, $english, $maths] = $this->classFive();
        $teacher = $this->actingAsRole($school, 'teacher');
        [$exam, $pe, $pm, $ali] = $school->run(function () use ($teacher, $section, $english, $maths) {
            $staff = Staff::create(['name' => 'Imran', 'user_id' => $teacher->id]);
            TeachingAssignment::create(['staff_id' => $staff->id, 'section_id' => $section->id, 'subject_id' => $maths->id]);
            $exam = Exam::create(['name' => 'Mid Term']);
            $pe = ExamSubject::create(['exam_id' => $exam->id, 'class_id' => $section->class_id, 'subject_id' => $english->id, 'max_marks' => 100, 'pass_marks' => 33]);
            $pm = ExamSubject::create(['exam_id' => $exam->id, 'class_id' => $section->class_id, 'subject_id' => $maths->id, 'max_marks' => 100, 'pass_marks' => 33]);

            return [$exam, $pe, $pm, Student::create(['name' => 'Ali', 'class_id' => $section->class_id, 'section_id' => $section->id, 'father_phone' => '03001112221'])];
        });

        $this->get($this->portal("exams/{$exam->id}/sections/{$section->id}/marks"))->assertOk()->assertSee('Mathematics')->assertDontSee('English');
        $this->put($this->portal("exams/{$exam->id}/sections/{$section->id}/marks"), ['cell' => [$pm->id => [$ali->id => '70'], $pe->id => [$ali->id => '99']]]);
        $this->assertSame([(int) $pm->id], ExamMark::withoutGlobalScopes()->pluck('exam_subject_id')->map(fn ($id) => (int) $id)->all());
        $this->assertInstanceOf(User::class, $teacher);
    }
}
