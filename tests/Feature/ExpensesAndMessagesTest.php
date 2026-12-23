<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Expense;
use App\Models\Homework;
use App\Models\Message;
use App\Models\Notice;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\School\FeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExpensesAndMessagesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: School, 1: Section, 2: Section, 3: Student, 4: User} school, own section, other section, child, parent */
    protected function school(): array
    {
        $school = $this->fullSchool();

        return [$school, ...$school->run(function () {
            $mine = SchoolClass::create(['name' => 'Class 4', 'sort_order' => 4])->sections()->create(['name' => 'A']);
            $other = SchoolClass::create(['name' => 'Class 5', 'sort_order' => 5])->sections()->create(['name' => 'A']);
            $child = Student::create(['name' => 'Zara Khan', 'class_id' => $mine->class_id, 'section_id' => $mine->id, 'father_phone' => '0321 5556666']);
            $parent = User::create(['name' => 'Imran Khan', 'phone' => '3215556666', 'password' => 'secret-pass-1', 'role' => 'parent']);
            $parent->children()->attach($child->id);

            return [$mine, $other, $child, $parent];
        })];
    }

    public function test_expenses_admin_records_spending_against_fees_collected(): void
    {
        Storage::fake();
        [$school] = $this->school();
        $this->actingAsAdmin($school, ['expenses']);
        $school->run(function () {
            $fees = app(FeeService::class);
            $fees->createInvoice(Student::first(), [['description' => 'Tuition fee', 'amount' => 50000]], 'Fee', today()->addDays(5), today()->startOfMonth());
            $fees->collect(Student::first(), 50000, 'cash', null, today(), null);
        });

        $this->get($this->portal('expenses'))->assertOk()->assertSee('No expenses for');
        $this->post($this->portal('expenses'), ['spent_on' => today()->addDay()->toDateString(), 'category' => 'Utilities', 'description' => 'x', 'amount' => 10, 'method' => 'cash'])->assertSessionHasErrors('spent_on');
        $this->post($this->portal('expenses'), [
            'spent_on' => today()->toDateString(), 'category' => 'Utilities', 'description' => 'Electricity bill', 'amount' => 12500, 'method' => 'bank',
            'paid_to' => 'LESCO', 'receipt' => UploadedFile::fake()->create('bill.pdf', 100, 'application/pdf'),
        ])->assertRedirect()->assertSessionHas('success');
        $this->post($this->portal('expenses'), ['spent_on' => today()->toDateString(), 'category' => 'Stationery', 'description' => 'Chalk', 'amount' => 500, 'method' => 'cash'])->assertSessionHasNoErrors();

        $expense = Expense::withoutGlobalScopes()->where('description', 'Electricity bill')->firstOrFail();
        $this->get($this->portal('expenses'))->assertOk()->assertSee('Electricity bill')->assertSee('13,000')->assertSee('37,000')->assertSee('Utilities');
        $this->get($this->portal("expenses/{$expense->id}/receipt"))->assertOk()->assertDownload('bill.pdf');
        $this->get($this->portal('expenses/export'))->assertOk()->assertDownload();
        $this->delete($this->portal("expenses/{$expense->id}"))->assertSessionHas('success');
        $this->assertNull(Expense::withoutGlobalScopes()->find($expense->id));

        // Fees-only admins and teachers can't open expenses.
        $this->actingAsAdmin($school, ['fees']);
        $this->get($this->portal('expenses'))->assertForbidden();
        $this->actingAsRole($school, 'teacher');
        $this->get($this->portal('expenses'))->assertForbidden();
    }

    public function test_parent_and_class_teacher_message_each_other(): void
    {
        [$school, $mine, $other, $child, $parent] = $this->school();
        $teacher = $this->actingAsTeacherOf($school, $mine);

        // Teachers write only about their own students.
        $stranger = $school->run(fn () => Student::create(['name' => 'Not Mine', 'class_id' => $other->class_id, 'section_id' => $other->id, 'father_phone' => '0300 0000000']));
        $this->post($this->portal('messages'), ['student_id' => $stranger->id, 'body' => 'Hi'])->assertSessionHasErrors('student_id');
        $this->post($this->portal('messages'), ['student_id' => $child->id, 'body' => 'Zara did very well in the test.'])->assertRedirect();
        $conversation = Conversation::withoutGlobalScopes()->firstOrFail();

        // The parent sees one unread message, reads it and replies.
        $this->actingAs($parent, 'school');
        $this->get($this->portal('messages'))->assertOk()->assertSee('Zara Khan')->assertSee('1 new');
        $this->get($this->portal("messages/{$conversation->id}"))->assertOk()->assertSee('Zara did very well in the test.');
        $this->get($this->portal('messages'))->assertDontSee('1 new');
        $this->post($this->portal("messages/{$conversation->id}"), ['body' => 'Thank you, Miss!'])->assertRedirect();

        $this->actingAs($teacher, 'school');
        $this->getJson($this->portal("messages/{$conversation->id}/poll?after=0"))->assertOk()->assertJsonPath('last', Message::withoutGlobalScopes()->max('id'))
            ->assertSee('Thank you, Miss!');

        // A parent can only write to their child's teachers.
        $this->actingAs($parent, 'school');
        $this->get($this->portal('messages/new'))->assertOk()->assertSee($teacher->name);
        $otherTeacher = $school->run(fn () => User::create(['name' => 'Other Teacher', 'email' => 'o@g.test', 'password' => 'x', 'role' => 'teacher']));
        $this->post($this->portal('messages'), ['student_id' => $child->id, 'teacher_id' => $otherTeacher->id, 'body' => 'Hello'])->assertSessionHasErrors('teacher_id');

        // Nobody else reads it; the principal can read but not write.
        $this->actingAs($otherTeacher, 'school');
        $this->get($this->portal("messages/{$conversation->id}"))->assertNotFound();
        $this->actingAsAdmin($school, array_keys(User::PERMISSIONS));
        $this->get($this->portal('messages'))->assertForbidden();
        $this->actingAsRole($school);
        $this->get($this->portal("messages/{$conversation->id}"))->assertOk()->assertSee('You can read this conversation');
        $this->post($this->portal("messages/{$conversation->id}"), ['body' => 'Principal here'])->assertNotFound();
    }

    public function test_teacher_announces_to_own_class_and_lesson_plans_stay_with_staff(): void
    {
        [$school, $mine, $other, $child, $parent] = $this->school();
        $teacher = $this->actingAsTeacherOf($school, $mine);
        $date = today()->toDateString();

        $this->post($this->portal('notices'), ['title' => 'All school', 'body' => 'x', 'audience' => 'everyone', 'publish_on' => $date])->assertSessionHasErrors('section_id');
        $this->post($this->portal('notices'), ['title' => 'Other class', 'body' => 'x', 'audience' => 'section', 'section_id' => $other->id, 'publish_on' => $date])->assertSessionHasErrors('section_id');
        $this->post($this->portal('notices'), ['title' => 'Picnic on Friday', 'body' => 'Bring lunch.', 'audience' => 'section', 'section_id' => $mine->id, 'publish_on' => $date, 'is_pinned' => 1])->assertSessionHas('success');
        $this->assertFalse((bool) Notice::withoutGlobalScopes()->where('title', 'Picnic on Friday')->value('is_pinned'));

        $this->post($this->portal('homework'), ['section_id' => $mine->id, 'type' => 'lesson_plan', 'title' => 'Fractions plan', 'date' => $date])->assertSessionHas('success');
        $this->post($this->portal('homework'), ['section_id' => $mine->id, 'type' => 'homework', 'title' => 'Exercise 4.2', 'date' => $date])->assertSessionHas('success');
        $this->assertSame('lesson_plan', Homework::withoutGlobalScopes()->where('title', 'Fractions plan')->value('type'));

        $this->actingAs($parent, 'school');
        $this->get($this->portal("my/children/{$child->id}"))->assertOk()->assertSee('Exercise 4.2')->assertDontSee('Fractions plan');
        $this->get($this->portal('my'))->assertSee('Picnic on Friday');

        // Someone else's announcement can't be deleted by a teacher.
        $notice = $school->run(fn () => Notice::create(['title' => 'Principal note', 'body' => 'x', 'audience' => 'everyone', 'publish_on' => today()]));
        $this->actingAs($teacher, 'school');
        $this->delete($this->portal("notices/{$notice->id}"))->assertForbidden();
    }
}
