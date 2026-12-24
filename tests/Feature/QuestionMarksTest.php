<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamQuestionMark;
use App\Models\ExamSubject;
use App\Models\PaperQuestion;
use App\Models\PaperSection;
use App\Models\QuestionPaper;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\School\QuestionMarking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionMarksTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $teacher;

    protected Section $section;

    protected Exam $exam;

    protected int $subject;

    /** @var list<Student> */
    protected array $students;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->fullSchool();
        $this->teacher = $this->actingAsRole($this->school, 'teacher');
        [$this->section, $this->exam, $this->subject, $this->students] = $this->school->run(function () {
            $staff = Staff::create(['name' => 'Mr Hamid', 'user_id' => $this->teacher->id]);
            $class = SchoolClass::create(['name' => 'Class 8']);
            $section = $class->sections()->create(['name' => 'A', 'class_teacher_id' => $staff->id]);
            $class->sections()->create(['name' => 'B']);
            $students = collect(['Ali', 'Sara', 'Bilal', 'Hina'])->map(fn ($n, $i) => Student::create(['name' => $n, 'roll_no' => $i + 1, 'class_id' => $class->id, 'section_id' => $section->id]))->all();

            return [$section, Exam::create(['name' => 'Final Term']), Subject::create(['name' => 'Science'])->id, $students];
        });
    }

    /** A paper for the exam: 4 MCQs (1 mark), then "attempt any 2" of 3 short questions (5 marks), in 2 sets. */
    protected function approvedPaper(string $expect = 'out of 14'): QuestionPaper
    {
        $this->post($this->portal('papers'), ['title' => 'Science final', 'exam_id' => $this->exam->id, 'class_id' => $this->section->class_id,
            'subject_id' => $this->subject, 'language' => 'en', 'starter' => 'board', 'paper_date' => '2027-03-10'])->assertRedirect();
        $paper = QuestionPaper::withoutGlobalScopes()->latest('id')->firstOrFail();
        [$a, $b, $c] = PaperSection::withoutGlobalScopes()->where('question_paper_id', $paper->id)->orderBy('position')->get()->all();
        $this->deleteJson($this->portal("papers/{$paper->id}/sections/{$c->id}"))->assertOk();

        foreach ([0, 1, 2, 3] as $right) {
            $id = $this->postJson($this->portal("papers/{$paper->id}/sections/{$a->id}/questions"), ['type' => 'mcq'])->json('added');
            $this->putJson($this->portal("papers/{$paper->id}/questions/{$id}"), ['body' => "<p>MCQ right {$right}</p>", 'chapter' => $right < 2 ? 'Cells' : 'Energy', 'marks' => 1,
                'options' => collect(['w', 'x', 'y', 'z'])->map(fn ($o, $i) => ['html' => $o, 'correct' => $i === $right])->all()])->assertOk();
        }
        foreach (['Define osmosis.', 'What is a cell wall?', 'Name two sources of energy.'] as $text) {
            $id = $this->postJson($this->portal("papers/{$paper->id}/sections/{$b->id}/questions"), ['type' => 'short'])->json('added');
            $this->putJson($this->portal("papers/{$paper->id}/questions/{$id}"), ['body' => "<p>{$text}</p>", 'marks' => 5])->assertOk();
        }
        $this->putJson($this->portal("papers/{$paper->id}/sections/{$b->id}"), ['attempt' => 2])->assertOk();
        $this->putJson($this->portal("papers/{$paper->id}"), ['settings' => ['sets' => 2]])->assertOk();
        $this->post($this->portal("papers/{$paper->id}/submit"))->assertSessionHas('success');

        $this->actingAsRole($this->school, 'principal');
        $this->post($this->portal("papers/{$paper->id}/approve"))->assertSessionHas('success', fn ($m) => str_contains($m, $expect));
        $this->actingAs($this->teacher, 'school');

        return $paper->fresh();
    }

    protected function examPaper(): ExamSubject
    {
        return ExamSubject::withoutGlobalScopes()->where('exam_id', $this->exam->id)->sole();
    }

    /** The letters that are all right on a set, for the objective section. */
    protected function rightLetters(QuestionPaper $paper, string $set, array $wrongAt = []): string
    {
        $section = PaperSection::withoutGlobalScopes()->where('question_paper_id', $paper->id)->orderBy('position')->first();
        $key = $this->school->fresh()->run(fn () => app(QuestionMarking::class)->keys($paper->fresh())[$set][$section->id]);

        return collect($key)->map(function ($k, $i) use ($wrongAt) {
            $pos = array_search($k['right'], $k['map'], true);

            return chr(97 + (in_array($i, $wrongAt, true) ? ($pos + 1) % 4 : $pos));
        })->join('');
    }

    public function test_approving_a_paper_sets_up_the_exam_paper(): void
    {
        $paper = $this->approvedPaper();
        $examPaper = $this->examPaper();

        $this->assertSame($paper->id, $examPaper->question_paper_id);
        $this->assertEquals(14, $examPaper->max_marks); // 4 × 1 + best 2 × 5
        $this->assertEquals(4.5, $examPaper->pass_marks); // 33% of 14, to the half mark
        $this->assertSame('2027-03-10', $examPaper->paper_date->toDateString());
        $this->get($this->portal("exams/{$this->exam->id}"))->assertOk()->assertSee('by question');
        $this->get($this->portal("papers/{$paper->id}"))->assertSee('Exam marks')->assertSee('out of 14');
    }

    public function test_marks_by_question_read_each_sets_letters_and_count_the_best_answers(): void
    {
        $paper = $this->approvedPaper();
        $examPaper = $this->examPaper();
        [$ali, $sara, $bilal, $hina] = $this->students;
        [$a, $b] = PaperSection::withoutGlobalScopes()->where('question_paper_id', $paper->id)->orderBy('position')->get()->all();
        $short = PaperQuestion::withoutGlobalScopes()->where('paper_section_id', $b->id)->orderBy('position')->pluck('id')->all();
        $url = $this->portal("exams/{$this->exam->id}/papers/{$examPaper->id}/sections/{$this->section->id}/questions");

        $this->get($url)->assertOk()->assertSee('letters')->assertSee('Q5')->assertSee('any 2');

        $this->put($url, [
            'set' => [$ali->id => 'A', $sara->id => 'B', $bilal->id => 'A', $hina->id => 'B'],
            'letters' => [
                $ali->id => [$a->id => $this->rightLetters($paper, 'A')],                // 4
                $sara->id => [$a->id => $this->rightLetters($paper, 'B', wrongAt: [2])], // 3 (set B key)
                $hina->id => [$a->id => substr($this->rightLetters($paper, 'B'), 0, 2).'-'], // 2, two not answered
            ],
            'q' => [
                $ali->id => [$short[0] => 5, $short[1] => 4, $short[2] => 3],   // best two: 9
                $sara->id => [$short[0] => 2.5],                                 // 2.5
                $hina->id => [$short[1] => 5, $short[2] => 5],                   // 10
            ],
            'absent' => [$bilal->id => 1],
            'remarks' => [$sara->id => 'Neat work'],
        ])->assertRedirect($url)->assertSessionHas('success');

        $totals = ExamMark::withoutGlobalScopes()->where('exam_subject_id', $examPaper->id)->get()->keyBy('student_id');
        $this->assertEquals(13, $totals[$ali->id]->marks);
        $this->assertEquals(5.5, $totals[$sara->id]->marks);
        $this->assertSame('B', $totals[$sara->id]->paper_set);
        $this->assertSame('Neat work', $totals[$sara->id]->remarks);
        $this->assertTrue($totals[$bilal->id]->is_absent);
        $this->assertNull($totals[$bilal->id]->marks);
        $this->assertEquals(12, $totals[$hina->id]->marks);

        // The option stored is the one as written: Ali's are all right, whatever set he sat
        $rows = ExamQuestionMark::withoutGlobalScopes()->where('student_id', $ali->id)->whereNotNull('chosen')->get();
        $this->assertCount(4, $rows);
        $rows->each(fn ($r) => $this->assertSame(PaperQuestion::withoutGlobalScopes()->find($r->paper_question_id)->correctIndex(), $r->chosen));
        $this->assertSame(0, ExamQuestionMark::withoutGlobalScopes()->where('student_id', $bilal->id)->count());

        // The sheet shows the letters again in the student's own set order
        $this->get($url)->assertOk()->assertSee('value="'.$this->rightLetters($paper, 'B', wrongAt: [2]).'"', false);

        // Totals page: question-marked students can't be changed there
        $this->put($this->portal("exams/{$this->exam->id}/papers/{$examPaper->id}/sections/{$this->section->id}"), ['marks' => [$ali->id => 1]]);
        $this->assertEquals(13, ExamMark::withoutGlobalScopes()->where('student_id', $ali->id)->value('marks'));

        // Analysis by question and chapter
        $this->get($this->portal("exams/{$this->exam->id}/papers/{$examPaper->id}/questions"))->assertOk()
            ->assertSee('Question analysis')->assertSee('MCQ right 0')->assertSee('Cells')->assertSee('Energy')
            ->assertViewHas('questions', fn ($q) => $q->pluck('number')->all() === [1, 2, 3, 4, 5, 6, 7]);

        // The paper can't be reopened any more
        $this->actingAsRole($this->school, 'principal');
        $this->post($this->portal("papers/{$paper->id}/reopen"))->assertSessionHas('error');
        $this->assertSame('approved', $paper->fresh()->status);
    }

    public function test_wrong_entries_save_nothing_and_say_why(): void
    {
        $paper = $this->approvedPaper();
        $examPaper = $this->examPaper();
        [$ali, $sara, $bilal] = $this->students;
        [$a, $b] = PaperSection::withoutGlobalScopes()->where('question_paper_id', $paper->id)->orderBy('position')->get()->all();
        $short = PaperQuestion::withoutGlobalScopes()->where('paper_section_id', $b->id)->value('id');
        $url = $this->portal("exams/{$this->exam->id}/papers/{$examPaper->id}/sections/{$this->section->id}/questions");

        $this->from($url)->put($url, [
            'letters' => [$ali->id => [$a->id => 'abcda'], $sara->id => [$a->id => 'abqd'], $bilal->id => [$a->id => 'ab']],
            'q' => [$bilal->id => [$short => 7]],
        ])->assertRedirect($url)->assertSessionHasErrors('marks');

        $errors = session('errors')->get('marks');
        $this->assertTrue(collect($errors)->contains(fn ($e) => str_contains($e, 'Ali') && str_contains($e, '5 answers')));
        $this->assertTrue(collect($errors)->contains(fn ($e) => str_contains($e, 'Sara') && str_contains($e, '"q"')));
        $this->assertTrue(collect($errors)->contains(fn ($e) => str_contains($e, 'Bilal') && str_contains($e, 'out of 5')));
        $this->assertSame(0, ExamMark::withoutGlobalScopes()->count());
        $this->assertSame(0, ExamQuestionMark::withoutGlobalScopes()->count());

        // Locked exam
        $this->exam->forceFill(['is_locked' => true])->save();
        $this->put($url, ['letters' => [$ali->id => [$a->id => 'a']]])->assertForbidden();
    }

    public function test_only_the_sections_teacher_marks_and_reopened_papers_fall_back_to_totals(): void
    {
        $paper = $this->approvedPaper();
        $examPaper = $this->examPaper();
        $other = Section::withoutGlobalScopes()->where('class_id', $this->section->class_id)->where('name', 'B')->sole();

        $this->get($this->portal("exams/{$this->exam->id}/papers/{$examPaper->id}/sections/{$other->id}/questions"))->assertForbidden();
        $this->actingAsRole($this->school, 'teacher');
        $this->get($this->portal("exams/{$this->exam->id}/papers/{$examPaper->id}/questions"))->assertForbidden();

        // Reopened before any marks by question: the sheet sends you to the totals page
        $this->actingAsRole($this->school, 'principal');
        $this->post($this->portal("papers/{$paper->id}/reopen"))->assertSessionHas('success');
        $this->get($this->portal("exams/{$this->exam->id}/papers/{$examPaper->id}/sections/{$this->section->id}/questions"))
            ->assertRedirect($this->portal("exams/{$this->exam->id}/papers/{$examPaper->id}/sections/{$this->section->id}"));
    }

    public function test_existing_marks_above_the_new_total_keep_the_old_maximum(): void
    {
        [$ali] = $this->students;
        $old = $this->school->run(function () use ($ali) {
            $p = ExamSubject::create(['exam_id' => $this->exam->id, 'class_id' => $this->section->class_id, 'subject_id' => $this->subject, 'max_marks' => 100, 'pass_marks' => 33]);
            ExamMark::create(['exam_subject_id' => $p->id, 'student_id' => $ali->id, 'marks' => 60]);

            return $p;
        });

        $this->approvedPaper(expect: '1 students already have more than 14 marks');
        $this->assertEquals(100, $old->fresh()->max_marks);
        $this->assertSame(1, ExamSubject::withoutGlobalScopes()->count());
    }
}
