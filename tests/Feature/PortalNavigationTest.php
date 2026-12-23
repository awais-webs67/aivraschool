<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\School\FeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PortalNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_person_gets_their_own_menu_and_account_items(): void
    {
        $school = $this->fullSchool();

        $this->actingAsRole($school);
        $this->get($this->portal('dashboard'))->assertOk()
            ->assertSee('Admins &amp; access', false)->assertSee('Billing')->assertSee('Help &amp; support', false)->assertDontSee('My leave');

        $this->actingAsRole($school, 'teacher');
        $this->get($this->portal('dashboard'))->assertOk()
            ->assertSee('My leave')->assertSee('My account')->assertDontSee('Billing')->assertDontSee('Admins &amp; access', false)->assertDontSee('>Fees<', false);
    }

    public function test_aivrasol_announcements_reach_the_principal_not_teachers(): void
    {
        $school = $this->fullSchool();
        Announcement::create(['title' => 'Planned maintenance tonight', 'body' => 'Back by 2am.', 'tone' => 'info', 'audience' => 'all', 'is_active' => true]);

        $this->actingAsRole($school);
        $this->get($this->portal('dashboard'))->assertSee('Planned maintenance tonight');
        $this->actingAsRole($school, 'teacher');
        $this->get($this->portal('dashboard'))->assertDontSee('Planned maintenance tonight');
    }

    public function test_my_account_changes_details_and_password(): void
    {
        $school = $this->fullSchool();
        $teacher = $this->actingAsRole($school, 'teacher');
        $school->run(fn () => User::create(['name' => 'P', 'phone' => '3001112222', 'password' => 'x', 'role' => 'parent']));

        $this->get($this->portal('account'))->assertOk()->assertSee('Change password');
        $this->put($this->portal('account'), ['name' => 'Ms Sara', 'phone' => '0300-1112222'])->assertSessionHasErrors('phone');
        $this->put($this->portal('account'), ['name' => 'Ms Sara', 'phone' => '0321 5556666'])->assertSessionHasNoErrors();
        $this->assertSame('3215556666', $teacher->fresh()->phone);

        $this->put($this->portal('account/password'), ['current_password' => 'wrong', 'password' => 'new-pass-12', 'password_confirmation' => 'new-pass-12'])->assertSessionHasErrors('current_password');
        $this->put($this->portal('account/password'), ['current_password' => 'secret-pass-1', 'password' => 'new-pass-12', 'password_confirmation' => 'new-pass-12'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('new-pass-12', $teacher->fresh()->password));
    }

    public function test_fee_overview_lists_a_family_payment_once(): void
    {
        $school = $this->fullSchool();
        [$ali] = $school->run(function () {
            $section = SchoolClass::create(['name' => 'Class 1'])->sections()->create(['name' => 'A']);
            $kids = collect(['Ali', 'Sara'])->map(fn ($n) => Student::create(['name' => $n, 'class_id' => $section->class_id, 'section_id' => $section->id, 'father_phone' => '0300 1234567']));
            $fees = app(FeeService::class);
            $kids->each(fn ($k) => $fees->createInvoice($k, [['description' => 'Tuition fee', 'amount' => 1000]], 'Fee', today()->addDays(5), today()->startOfMonth()));
            $fees->collectFamily($kids[0]->family, 2000, 'cash', null, today(), null);

            return $kids;
        });

        $this->actingAsRole($school, 'accountant');
        $response = $this->get($this->portal('fees'))->assertOk()->assertSee('2,000');
        $this->assertMatchesRegularExpression('/(Ali, Sara|Sara, Ali)/', $response->getContent());
        $this->assertSame(1, substr_count($response->getContent(), 'RC-000001,'));
    }
}
