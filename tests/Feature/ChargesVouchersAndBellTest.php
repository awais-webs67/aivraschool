<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\FeeHead;
use App\Models\FeeInvoice;
use App\Models\FeeStructure;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentFeeHead;
use App\Models\Subject;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Findings 6–8: charges only some students pay, what vouchers print, and the bell. */
class ChargesVouchersAndBellTest extends TestCase
{
    use RefreshDatabase;

    public function test_transport_is_billed_only_to_students_who_take_it_at_their_own_rate(): void
    {
        $school = $this->fullSchool();
        [$ali, $sara, $bilal, $transport, $section] = $school->run(function () {
            $class = SchoolClass::create(['name' => 'Class 3']);
            $section = $class->sections()->create(['name' => 'A']);
            $tuition = FeeHead::create(['name' => 'Tuition fee', 'frequency' => 'monthly']);
            $transport = FeeHead::create(['name' => 'Transport fee', 'frequency' => 'monthly', 'optional' => true]);
            FeeStructure::create(['class_id' => $class->id, 'fee_head_id' => $tuition->id, 'amount' => 3000]);
            FeeStructure::create(['class_id' => $class->id, 'fee_head_id' => $transport->id, 'amount' => 1500]);
            $kid = fn ($n, $p) => Student::create(['name' => $n, 'class_id' => $class->id, 'section_id' => $section->id, 'father_phone' => $p]);

            return [$kid('Ali', '03001110001'), $kid('Sara', '03001110002'), $kid('Bilal', '03001110003'), $transport, $section];
        });
        $this->actingAsRole($school, 'accountant');

        // Ali takes the van at the class rate, Sara at her own (lives further), Bilal doesn't
        $this->get($this->portal("fees/students/{$ali->id}"))->assertOk()->assertSee('Extra charges')->assertSee('Transport fee');
        $this->put($this->portal("fees/students/{$ali->id}/charges"), ['take' => [$transport->id => 1], 'amount' => [$transport->id => '']])->assertSessionHas('success');
        $this->put($this->portal("fees/students/{$sara->id}/charges"), ['take' => [$transport->id => 1], 'amount' => [$transport->id => '2200']]);
        $this->get($this->portal('fees/setup'))->assertOk()->assertSee('2 students');

        $heads = $school->run(fn () => FeeHead::pluck('id')->all());
        $this->post($this->portal('fees/generate'), ['month' => now()->format('Y-m'), 'due_date' => today()->addDays(10)->toDateString(), 'heads' => $heads])->assertRedirect();
        $totals = FeeInvoice::withoutGlobalScopes()->get()->mapWithKeys(fn ($i) => [$i->student_id => (float) $i->total]);
        $this->assertEquals([$ali->id => 4500.0, $sara->id => 5200.0, $bilal->id => 3000.0], $totals->sortKeys()->all());

        // Ali stops taking it; switching the fee back to "every student" bills the class rate to all
        $this->put($this->portal("fees/students/{$ali->id}/charges"), ['take' => []]);
        $this->assertSame(1, StudentFeeHead::withoutGlobalScopes()->count());
        $this->put($this->portal("fees/heads/{$transport->id}"), ['optional' => 0])->assertSessionHas('success');
        $this->assertFalse($school->run(fn () => $transport->fresh()->optional));
        $this->assertTrue($section->exists);
    }

    public function test_vouchers_print_where_to_pay_and_name_the_discount(): void
    {
        $school = $this->fullSchool();
        $school->run(function () {
            $class = SchoolClass::create(['name' => 'Class 1']);
            $section = $class->sections()->create(['name' => 'A']);
            $tuition = FeeHead::create(['name' => 'Tuition fee', 'frequency' => 'monthly']);
            FeeStructure::create(['class_id' => $class->id, 'fee_head_id' => $tuition->id, 'amount' => 4000]);
            Student::create(['name' => 'Hira', 'class_id' => $class->id, 'section_id' => $section->id, 'father_phone' => '03001110009', 'fee_discount' => 50, 'category' => 'Scholarship']);
        });
        $this->actingAsRole($school, 'accountant');
        $this->put($this->portal('fees/setup'), [
            'due_day' => 10, 'bank_name' => 'Meezan Bank, Bosan Road', 'account_title' => 'Al-Noor Public School',
            'account_no' => 'PK36MEZN0001234567890', 'pay_note' => 'Keep your copy as proof.',
        ])->assertSessionHas('success');

        $heads = $school->run(fn () => FeeHead::pluck('id')->all());
        $this->post($this->portal('fees/generate'), ['month' => now()->format('Y-m'), 'due_date' => today()->addDays(10)->toDateString(), 'heads' => $heads]);
        $this->assertSame('Scholarship 50%', FeeInvoice::withoutGlobalScopes()->value('discount_note'));

        $this->get($this->portal('fees/vouchers/print?month='.now()->format('Y-m')))->assertOk()
            ->assertSee('Pay at Meezan Bank, Bosan Road')->assertSee('PK36MEZN0001234567890')->assertSee('Keep your copy as proof.')
            ->assertSee('Scholarship 50%');
    }

    public function test_the_bell_tells_parents_and_staff_and_clears_when_read(): void
    {
        $school = $this->fullSchool();
        [$ali, $section] = $school->run(function () {
            $class = SchoolClass::create(['name' => 'Class 4']);
            $section = $class->sections()->create(['name' => 'A']);
            $class->subjects()->attach(Subject::create(['name' => 'English'])->id);

            return [Student::create(['name' => 'Ali Raza', 'class_id' => $class->id, 'section_id' => $section->id, 'father_phone' => '03211234567']), $section];
        });
        $parent = $school->run(function () use ($ali) {
            $p = User::create(['name' => 'Raza Ahmed', 'phone' => '03211234567', 'password' => 'secret-pass-1', 'role' => 'parent']);
            $p->children()->attach($ali->id);

            return $p;
        });
        $teacher = $this->actingAsTeacherOf($school, $section);

        // Absent today, then corrected: the alert is taken back
        $this->post($this->portal("attendance/sections/{$section->id}"), ['date' => today()->toDateString(), 'status' => [$ali->id => 'absent']]);
        $this->assertSame('Ali Raza is absent today', UserNotification::withoutGlobalScopes()->where('user_id', $parent->id)->value('title'));
        $this->post($this->portal("attendance/sections/{$section->id}"), ['date' => today()->toDateString(), 'status' => [$ali->id => 'present']]);
        $this->assertSame(0, UserNotification::withoutGlobalScopes()->where('kind', 'absent')->count());

        // Diary twice in a day: one line for the parent, with the latest text
        $english = $school->run(fn () => Subject::first());
        foreach (['Learn the poem', 'Learn the poem and write it'] as $text) {
            $this->put($this->portal('homework/sheet'), ['section_id' => $section->id, 'date' => today()->toDateString(), 'line' => [$english->id => $text]]);
        }
        $diary = UserNotification::withoutGlobalScopes()->where('user_id', $parent->id)->where('kind', 'diary')->sole();
        $this->assertSame('English: Learn the poem and write it', $diary->body);

        // Teacher writes; the parent's bell counts it, and reading the conversation clears it
        $this->post($this->portal('messages'), ['student_id' => $ali->id, 'body' => 'Ali did very well today.']);
        $this->assertSame(0, UserNotification::withoutGlobalScopes()->where('user_id', $teacher->id)->count()); // never the sender

        $this->actingAs($parent, 'school');
        $this->getJson($this->portal('notifications/count'))->assertExactJson(['unread' => 2]);
        $this->get($this->portal('my'))->assertSee('Notifications, 2 new')->assertSee($teacher->name.' wrote about Ali Raza');
        $message = UserNotification::withoutGlobalScopes()->where('kind', 'message')->sole();
        $this->get($this->portal("notifications/{$message->id}"))->assertRedirect($message->url);
        $this->getJson($this->portal('notifications/count'))->assertExactJson(['unread' => 1]);
        $this->get($this->portal("my/children/{$ali->id}"))->assertOk(); // opening the child reads the diary line
        $this->getJson($this->portal('notifications/count'))->assertExactJson(['unread' => 0]);

        // The parent replies: the teacher is told. Nobody opens someone else's notification.
        $conversation = $school->run(fn () => Conversation::first());
        $this->post($this->portal("messages/{$conversation->id}"), ['body' => 'Thank you!']);
        $forTeacher = UserNotification::withoutGlobalScopes()->where('user_id', $teacher->id)->sole();
        $this->get($this->portal("notifications/{$forTeacher->id}"))->assertNotFound();
    }

    public function test_leave_requests_and_announcements_reach_the_right_people(): void
    {
        $school = $this->fullSchool();
        $principal = User::withoutGlobalScopes()->where('school_id', $school->id)->where('role', 'principal')->first();
        $teacher = $this->actingAsRole($school, 'teacher');
        $school->run(fn () => Staff::create(['name' => 'Ayesha', 'user_id' => $teacher->id]));

        $this->post($this->portal('leave'), ['from_date' => today()->addDay()->toDateString(), 'to_date' => today()->addDays(2)->toDateString(), 'type' => 'casual', 'reason' => 'Family wedding'])->assertSessionHas('success');
        $this->assertSame('Ayesha asked for 2 days of leave', UserNotification::withoutGlobalScopes()->where('user_id', $principal->id)->value('title'));

        $this->actingAs($principal, 'school');
        $this->post($this->portal('notices'), ['title' => 'Staff meeting', 'body' => 'Friday at 1 pm.', 'audience' => 'staff', 'publish_on' => today()->toDateString()]);
        $this->assertSame(1, UserNotification::withoutGlobalScopes()->where('kind', 'notice')->where('user_id', $teacher->id)->count());
        $this->assertSame(0, UserNotification::withoutGlobalScopes()->where('kind', 'notice')->where('user_id', $principal->id)->count());
    }

    /** The site's security policy blocks inline event handlers, so they would silently do nothing. */
    public function test_views_use_no_inline_event_handlers(): void
    {
        $offending = collect(File::allFiles(resource_path('views')))
            ->filter(fn ($f) => preg_match('/\son(click|change|input|submit|load|keyup|keydown)\s*=/i', $f->getContents()))
            ->map(fn ($f) => $f->getRelativePathname())->values()->all();

        $this->assertSame([], $offending);
    }
}
