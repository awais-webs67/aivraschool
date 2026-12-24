<?php

namespace Tests\Feature;

use App\Models\BankQuestion;
use App\Models\PaperQuestion;
use App\Models\PaperSection;
use App\Models\QuestionPaper;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Subject;
use App\Models\User;
use App\Services\School\PaperPrinter;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuestionPapersTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: School, 1: User, 2: int, 3: int, 4: int} school, teacher, own class, other class, subject */
    protected function setUpSchool(): array
    {
        $school = $this->fullSchool();
        $teacher = $this->actingAsRole($school, 'teacher');
        [$mine, $other, $subject] = $school->run(function () use ($teacher) {
            $staff = Staff::create(['name' => 'Ms Ayesha', 'user_id' => $teacher->id]);
            $mine = SchoolClass::create(['name' => 'Class 7']);
            $mine->sections()->create(['name' => 'A', 'class_teacher_id' => $staff->id]);
            $other = SchoolClass::create(['name' => 'Class 9']);
            $other->sections()->create(['name' => 'A']);
            $subject = Subject::create(['name' => 'Mathematics']);

            return [$mine->id, $other->id, $subject->id];
        });

        return [$school, $teacher, $mine, $other, $subject];
    }

    protected function newPaper(int $class, int $subject, array $extra = []): QuestionPaper
    {
        $this->post($this->portal('papers'), $extra + [
            'title' => 'Mid-term 2026', 'class_id' => $class, 'subject_id' => $subject, 'language' => 'en', 'starter' => 'board', 'duration_minutes' => 120,
        ])->assertRedirect();

        return QuestionPaper::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    protected function addQuestion(QuestionPaper $paper, PaperSection $section, string $type, array $fields): PaperQuestion
    {
        $id = $this->postJson($this->portal("papers/{$paper->id}/sections/{$section->id}/questions"), ['type' => $type])->assertOk()->json('added');
        $this->putJson($this->portal("papers/{$paper->id}/questions/{$id}"), $fields)->assertOk();

        return PaperQuestion::withoutGlobalScopes()->findOrFail($id);
    }

    public function test_teacher_writes_a_paper_with_answers_and_the_key_matches_every_set(): void
    {
        [$school, $teacher, $mine, $other, $subject] = $this->setUpSchool();

        // Only the teacher's own classes
        $this->post($this->portal('papers'), ['title' => 'X', 'class_id' => $other, 'subject_id' => $subject, 'language' => 'en', 'starter' => 'board'])->assertSessionHasErrors('class_id');

        $paper = $this->newPaper($mine, $subject);
        $this->get($this->portal("papers/{$paper->id}"))->assertOk()->assertSee('Section A: Objective')->assertSee('Section C: Long questions');
        [$a, $b, $c] = PaperSection::withoutGlobalScopes()->where('question_paper_id', $paper->id)->orderBy('position')->get()->all();

        // MCQs: the right option is kept, a second "right" option is ignored, scripts are removed
        $mcqs = [];
        foreach ([['2 + 3 =', 2], ['Square root of 81', 0], ['10 ÷ 2 =', 3], ['Value of π (2 d.p.)', 1]] as [$text, $right]) {
            $options = collect(['4', '9', '5', '7'])->map(fn ($o, $i) => ['html' => "<p>{$o}</p>", 'correct' => $i === $right])->all();
            $mcqs[] = $this->addQuestion($paper, $a, 'mcq', ['body' => "<p>{$text}<script>alert(1)</script><img src=x onerror=alert(1)></p>", 'options' => $options, 'marks' => 1]);
        }
        $twoRight = $this->addQuestion($paper, $a, 'mcq', ['body' => '<p>Pick</p>', 'options' => [['html' => 'a', 'correct' => true], ['html' => 'b', 'correct' => true], ['html' => 'c']], 'marks' => 1]);
        $this->assertSame(0, $twoRight->correctIndex());
        $this->assertSame([true, false, false], array_column($twoRight->options, 'correct'));
        $this->assertStringNotContainsString('script', $mcqs[0]->body);
        $this->assertStringNotContainsString('onerror', $mcqs[0]->body);

        $tf = $this->addQuestion($paper, $a, 'true_false', ['body' => '<p>A triangle has three sides.</p>', 'answer' => 'true']);
        $match = $this->addQuestion($paper, $a, 'matching', ['body' => '<p>Match the shapes.</p>', 'marks' => 3, 'options' => [
            ['left' => 'Triangle', 'right' => '3 sides'], ['left' => 'Square', 'right' => '4 sides'], ['left' => 'Hexagon', 'right' => '6 sides'],
        ]]);

        // Short questions: attempt any 2 of 3, 2 marks each
        foreach (['Define a prime number.', 'What is an integer?', 'Write the formula for the area of a circle.'] as $text) {
            $this->addQuestion($paper, $b, 'short', ['body' => "<p>{$text}</p>", 'answer' => '<p>Marking points</p>', 'marks' => 2]);
        }
        $this->putJson($this->portal("papers/{$paper->id}/sections/{$b->id}"), ['attempt' => 2])->assertOk();

        // Section C is empty, so it can't be sent yet
        $this->post($this->portal("papers/{$paper->id}/submit"))->assertSessionHas('error');
        $state = $this->deleteJson($this->portal("papers/{$paper->id}/sections/{$c->id}"))->assertOk()->json('state');

        // 5 MCQs + 1 true/false + matching 3 + best 2 of the short questions (4) = 13
        $this->assertEquals(13, $state['total']);
        $this->assertSame([], $state['problems']);
        $this->assertSame('Attempt any 2 of 3: 2 × 2 = 4', $school->run(fn () => app(PaperPrinter::class)->summary(PaperSection::with('questions')->find($b->id))));

        // Every set's key gives the label of the option that is right in that set
        $printer = app(PaperPrinter::class);
        $paper = $paper->fresh();
        foreach (['A', 'B', 'C'] as $set) {
            $built = $school->run(fn () => $printer->build($paper->fresh(), $set));
            $key = collect($built['key'])->keyBy('number');
            foreach ($built['sections'] as $part) {
                foreach ($part['questions'] as $row) {
                    if ($row['q']->type === 'mcq') {
                        $right = collect($row['options'])->firstWhere('correct', true);
                        $this->assertSame('('.$right['label'].')', $key[$row['number']]['answer'], "Set {$set}, Q{$row['number']}");
                    }
                    if ($row['q']->type === 'matching') {
                        // "1 → B" means left item 1 matches the right item printed as B
                        foreach (explode(', ', $key[$row['number']]['answer']) as $pair) {
                            [$l, $r] = explode(' → ', $pair);
                            $left = $row['left'][(int) $l - 1]['text'];
                            $printed = collect($row['right'])->firstWhere('label', $r)['text'];
                            $this->assertSame(['Triangle' => '3 sides', 'Square' => '4 sides', 'Hexagon' => '6 sides'][$left], $printed);
                        }
                    }
                }
            }
            $this->assertSame('True', $key->firstWhere('type', 'true_false')['answer']);
        }
        // Set A keeps the order as written; a set's order is the same each time it is printed
        $setA = $school->run(fn () => $printer->build($paper->fresh(), 'A'));
        $this->assertSame('(c)', $setA['key'][0]['answer']);
        $this->assertEquals(
            $school->run(fn () => collect($printer->build($paper->fresh(), 'B')['key'])->pluck('answer')->all()),
            $school->run(fn () => collect($printer->build($paper->fresh(), 'B')['key'])->pluck('answer')->all()),
        );

        $this->get($this->portal("papers/{$paper->id}/print"))->assertOk()->assertSee('Square root of 81')->assertDontSee('Marking points')->assertDontSee('alert(1)', false);
        $this->get($this->portal("papers/{$paper->id}/key"))->assertOk()->assertSee('Answer key')->assertSee('Marking points');

        // Send for approval: now locked for the teacher
        $this->post($this->portal("papers/{$paper->id}/submit"))->assertSessionHas('success');
        $this->assertSame('submitted', $paper->fresh()->status);
        $this->putJson($this->portal("papers/{$paper->id}/questions/{$tf->id}"), ['answer' => 'false'])->assertStatus(423);
        $this->postJson($this->portal("papers/{$paper->id}/sections/{$a->id}/questions"), ['type' => 'mcq'])->assertStatus(423);

        // The principal sees it waiting, can fix a question, and approves it
        $this->actingAsRole($school, 'principal');
        $this->get($this->portal('papers'))->assertOk()->assertSee('Mid-term 2026')->assertSee('Waiting for approval');
        $this->putJson($this->portal("papers/{$paper->id}/questions/{$match->id}"), ['marks' => 3])->assertOk();
        $this->post($this->portal("papers/{$paper->id}/approve"))->assertSessionHas('success');
        $this->assertSame('approved', $paper->fresh()->status);
        $this->putJson($this->portal("papers/{$paper->id}/questions/{$tf->id}"), ['answer' => 'false'])->assertStatus(423);
        $this->post($this->portal("papers/{$paper->id}/reopen"))->assertSessionHas('success');
        $this->assertSame('draft', $paper->fresh()->status);

        $this->assertDatabaseHas('activity_logs', ['action' => 'paper.approved', 'subject_id' => $paper->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'paper.reopened', 'subject_id' => $paper->id]);
    }

    public function test_principal_sends_a_paper_back_with_a_note(): void
    {
        [$school, $teacher, $mine, , $subject] = $this->setUpSchool();
        $paper = $this->newPaper($mine, $subject, ['starter' => 'objective']);
        $a = PaperSection::withoutGlobalScopes()->where('question_paper_id', $paper->id)->firstOrFail();
        $this->addQuestion($paper, $a, 'fill', ['body' => '<p>7 × 8 = ______</p>', 'answer' => '<p>56</p>']);
        $mcq = $this->addQuestion($paper, $a, 'mcq', ['body' => '<p>Even number?</p>', 'options' => [['html' => '3'], ['html' => '4']]]);

        // An MCQ with no right option can't go for approval
        $this->post($this->portal("papers/{$paper->id}/submit"))->assertSessionHas('error', fn ($m) => str_contains($m, 'Mark the right option'));
        $this->putJson($this->portal("papers/{$paper->id}/questions/{$mcq->id}"), ['options' => [['html' => '3'], ['html' => '4', 'correct' => true]]])->assertOk();
        $this->post($this->portal("papers/{$paper->id}/submit"))->assertSessionHas('success');

        $this->actingAsRole($school, 'principal');
        $this->post($this->portal("papers/{$paper->id}/return"), [])->assertSessionHasErrors('review_note');
        $this->post($this->portal("papers/{$paper->id}/return"), ['review_note' => 'Add two more questions from chapter 4.'])->assertSessionHas('success');

        $this->actingAs($teacher, 'school');
        $this->get($this->portal("papers/{$paper->id}"))->assertOk()->assertSee('Sent back for changes')->assertSee('Add two more questions from chapter 4.');
        $this->postJson($this->portal("papers/{$paper->id}/sections/{$a->id}/questions"), ['type' => 'mcq'])->assertOk();
    }

    public function test_papers_stay_private_to_their_author_and_approvers(): void
    {
        [$school, $teacher, $mine, , $subject] = $this->setUpSchool();
        $paper = $this->newPaper($mine, $subject);
        Storage::fake();
        $url = $this->post($this->portal("papers/{$paper->id}/images"), ['image' => UploadedFile::fake()->image('diagram.png', 400, 300)])->assertOk()->json('url');
        $this->assertMatchesRegularExpression('#^/greenfield/exams/paper-images/\d+$#', $url);
        $this->get('http://localhost'.$url)->assertOk();
        // The editor's picture survives cleaning; outside pictures don't
        $this->assertStringContainsString($url, RichText::clean('<p><img src="'.$url.'" alt="Diagram"></p>'));
        $this->assertSame('<p>x</p>', RichText::clean('<p>x<img src="https://tracker.test/p.gif"></p>'));

        // Another teacher, a parent and another school can't see it
        $this->actingAsRole($school, 'teacher');
        $this->get($this->portal('papers'))->assertOk()->assertDontSee('Mid-term 2026');
        foreach (["papers/{$paper->id}", "papers/{$paper->id}/print", "papers/{$paper->id}/key", ltrim(str_replace('/greenfield/', '', $url), '/')] as $path) {
            $this->get($this->portal($path))->assertNotFound();
        }
        $this->putJson($this->portal("papers/{$paper->id}"), ['title' => 'Mine now'])->assertNotFound();

        $this->actingAsRole($school, 'parent');
        $this->get($this->portal("papers/{$paper->id}"))->assertForbidden();

        // An exams admin approves papers; an accountant has no papers at all
        $this->actingAsRole($school, 'school_admin', ['permissions' => ['exams']]);
        $this->get($this->portal("papers/{$paper->id}"))->assertOk();
        $this->actingAsRole($school, 'accountant');
        $this->get($this->portal('papers'))->assertForbidden();

        $other = $this->fullSchool('riverside');
        $this->actingAsRole($other, 'principal');
        $this->get($this->portal("papers/{$paper->id}", 'riverside'))->assertNotFound();
        $this->assertSame('Mid-term 2026', $paper->fresh()->title);
    }

    public function test_questions_go_to_the_bank_and_into_later_papers(): void
    {
        [$school, $teacher, $mine, , $subject] = $this->setUpSchool();
        $first = $this->newPaper($mine, $subject);
        $a = PaperSection::withoutGlobalScopes()->where('question_paper_id', $first->id)->orderBy('position')->firstOrFail();
        $q = $this->addQuestion($first, $a, 'mcq', ['body' => '<p>LCM of 4 and 6?</p>', 'chapter' => 'Chapter 2: LCM and HCF',
            'options' => [['html' => '12', 'correct' => true], ['html' => '24'], ['html' => '6'], ['html' => '2']]]);
        $empty = $this->postJson($this->portal("papers/{$first->id}/sections/{$a->id}/questions"), ['type' => 'short'])->json('added');

        $this->postJson($this->portal("papers/{$first->id}/questions/{$empty}/bank"))->assertStatus(422);
        $this->postJson($this->portal("papers/{$first->id}/questions/{$q->id}/bank"))->assertOk();
        $bank = BankQuestion::withoutGlobalScopes()->sole();
        $this->assertSame('Chapter 2: LCM and HCF', $bank->chapter);

        $second = $this->newPaper($mine, $subject, ['title' => 'Final term 2026']);
        $a2 = PaperSection::withoutGlobalScopes()->where('question_paper_id', $second->id)->orderBy('position')->firstOrFail();
        $this->getJson($this->portal("papers/{$second->id}/bank?q=LCM"))->assertOk()->assertJsonPath('questions.0.id', $bank->id)->assertJsonPath('questions.0.in_paper', false);
        $this->postJson($this->portal("papers/{$second->id}/sections/{$a2->id}/from-bank"), ['ids' => [$bank->id]])->assertOk();
        $this->getJson($this->portal("papers/{$second->id}/bank"))->assertJsonPath('questions.0.in_paper', true);

        $copy = PaperQuestion::withoutGlobalScopes()->where('question_paper_id', $second->id)->sole();
        $this->assertSame(0, $copy->correctIndex());
        $this->assertSame(1, $bank->fresh()->times_used);

        // Changing the paper's copy doesn't change the bank
        $this->putJson($this->portal("papers/{$second->id}/questions/{$copy->id}"), ['body' => '<p>LCM of 8 and 12?</p>'])->assertOk();
        $this->assertStringContainsString('4 and 6', $bank->fresh()->body);
        $this->get($this->portal('papers/bank'))->assertOk()->assertSee('LCM of 4 and 6');

        // Copying a whole paper
        $this->post($this->portal("papers/{$first->id}/copy"))->assertRedirect();
        $this->assertSame(3, QuestionPaper::withoutGlobalScopes()->count());
    }

    public function test_urdu_paper_prints_right_to_left_with_urdu_labels(): void
    {
        [$school, $teacher, $mine, , $subject] = $this->setUpSchool();
        $paper = $this->newPaper($mine, $subject, ['language' => 'ur', 'starter' => 'objective', 'title' => 'ششماہی امتحان']);
        $a = PaperSection::withoutGlobalScopes()->where('question_paper_id', $paper->id)->firstOrFail();
        $this->addQuestion($paper, $a, 'mcq', ['body' => '<p dir="rtl">پاکستان کا دارالحکومت کون سا ہے؟</p>',
            'options' => [['html' => 'لاہور'], ['html' => 'اسلام آباد', 'correct' => true], ['html' => 'کراچی']]]);

        $this->get($this->portal("papers/{$paper->id}/print"))->assertOk()
            ->assertSee('dir="rtl"', false)->assertSee('lang="ur"', false)
            ->assertSee('پاکستان کا دارالحکومت')->assertSee('(الف)')->assertSee('کل نمبر')
            ->assertSee('حصہ الف: معروضی حصہ')->assertSee('درست جواب کا انتخاب کریں')->assertSee('نیک تمنائیں')->assertDontSee('Best of luck');
        $this->get($this->portal("papers/{$paper->id}/key"))->assertOk()->assertSee('(ب)')->assertSee('اسلام آباد');
    }

    public function test_school_sets_its_paper_design(): void
    {
        [$school, $teacher, $mine, , $subject] = $this->setUpSchool();
        $this->get($this->portal('papers/design'))->assertForbidden();

        $this->actingAsRole($school, 'principal');
        $design = ['header' => 'boxed', 'mcq_columns' => 4, 'font_size' => 14, 'sets' => 2, 'show_logo' => 0, 'show_marks' => 1, 'objective_separate' => 1, 'footer' => 'Do your best'];
        $this->put($this->portal('papers/design'), $design + ['fields' => ['name', 'nonsense']])->assertSessionHasErrors('fields.1');
        $this->put($this->portal('papers/design'), $design + ['fields' => ['roll_no', 'name']])->assertSessionHas('success');

        $school = $school->fresh();
        $paper = $school->run(fn () => QuestionPaper::create(['class_id' => $mine, 'subject_id' => $subject, 'title' => 'Test', 'created_by' => $teacher->id]));
        $layout = $school->run(fn () => $paper->fresh()->layout());
        $this->assertSame(['boxed', 4, 2, false, ['name', 'roll_no']], [$layout['header'], $layout['mcq_columns'], $layout['sets'], $layout['show_logo'], $layout['fields']]);

        // A paper can change the school's choice for itself
        $this->putJson($this->portal("papers/{$paper->id}"), ['settings' => ['mcq_columns' => 1]])->assertOk();
        $this->assertSame(1, $school->fresh()->run(fn () => $paper->fresh()->layout()['mcq_columns']));
        $this->get($this->portal("papers/{$paper->id}/print?set=B"))->assertOk()->assertSee('Set B');
    }

    public function test_default_section_letters_follow_their_place(): void
    {
        [$school, $teacher, $mine, , $subject] = $this->setUpSchool();
        $paper = $this->newPaper($mine, $subject, ['starter' => 'written']); // A: short, B: long
        $state = $this->postJson($this->portal("papers/{$paper->id}/sections"), ['kind' => 'objective'])->json('state');
        $objective = collect($state['sections'])->firstWhere('kind', 'objective')['id'];
        $long = collect($state['sections'])->firstWhere('kind', 'long')['id'];
        $this->putJson($this->portal("papers/{$paper->id}/sections/{$long}"), ['title' => 'Essay'])->assertOk();

        $this->postJson($this->portal("papers/{$paper->id}/sections/{$objective}/move"), ['direction' => 'up']);
        $state = $this->postJson($this->portal("papers/{$paper->id}/sections/{$objective}/move"), ['direction' => 'up'])->json('state');
        $this->assertSame(['Section A: Objective', 'Section B: Short questions', 'Essay'], array_column($state['sections'], 'title'));
    }
}
