<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use App\Support\SchoolFeatures;
use App\Support\SchoolMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeaturesAndMenuTest extends TestCase
{
    use RefreshDatabase;

    /** A school as a new one starts: no saved feature choice. */
    protected function newSchool(): School
    {
        $school = $this->fullSchool();
        $school->putSettings(['features' => null]);

        return $school->fresh();
    }

    /** @return list<string> menu labels */
    protected function menu(School $school, User $user): array
    {
        return $school->run(fn () => collect(SchoolMenu::for($user, $school))->flatten(1)->pluck('label')->all());
    }

    public function test_a_new_school_starts_with_the_core_and_exams_only(): void
    {
        $school = $this->newSchool();
        $principal = $this->actingAsRole($school, 'principal');

        $this->assertSame(['exams'], $school->run(fn () => SchoolFeatures::enabled()));
        $menu = $this->menu($school, $principal);
        foreach (['Home', 'Admissions', 'Students', 'Attendance', 'Diary & homework', 'Announcements', 'Exams & results', 'Fees', 'Expenses', 'Reports', 'Staff', 'Admins & access', 'School setup'] as $item) {
            $this->assertContains($item, $menu);
        }
        foreach (['Timetable', 'Question papers', 'Discipline', 'Class observations', 'Front office', 'Certificates & ID cards', 'Families', 'Leave requests', 'Classes & sections', 'Subjects'] as $item) {
            $this->assertNotContains($item, $menu);
        }
        $this->assertLessThanOrEqual(15, count($menu));

        // Switched-off parts can't be opened by address either
        $this->get($this->portal('timetable'))->assertForbidden();
        $this->get($this->portal('papers'))->assertForbidden();
        $this->get($this->portal('discipline'))->assertForbidden();
    }

    public function test_the_principal_turns_features_on_and_off(): void
    {
        $school = $this->newSchool();
        $principal = $this->actingAsRole($school, 'principal');

        $this->get($this->portal('setup/features'))->assertOk()->assertSee('Always on')->assertSee('Class observations');
        // Question papers need exams: turning them on brings exams with them
        $this->put($this->portal('setup/features'), ['features' => ['timetable', 'question_papers']])->assertSessionHas('success');

        $school = $school->fresh();
        $this->assertEqualsCanonicalizing(['timetable', 'question_papers', 'exams'], $school->run(fn () => SchoolFeatures::enabled()));
        $menu = $this->menu($school, $principal);
        $this->assertContains('Timetable', $menu);
        $this->assertContains('Question papers', $menu);
        $this->get($this->portal('timetable'))->assertOk();

        $this->put($this->portal('setup/features'), ['features' => []])->assertSessionHas('success');
        $this->assertNotContains('Exams & results', $this->menu($school->fresh(), $principal));
        $this->get($this->portal('exams'))->assertForbidden();

        // Only the principal decides
        $this->actingAsRole($school, 'school_admin', ['permissions' => ['students']]);
        $this->get($this->portal('setup/features'))->assertForbidden();
    }

    public function test_tabs_replace_separate_menu_items(): void
    {
        $school = $this->fullSchool();
        $principal = $this->actingAsRole($school, 'principal');

        // Families sit under Students, leave requests under Staff, settings under School setup
        $this->get($this->portal('families'))->assertOk()->assertSee('aria-label="Students"', false);
        $this->get($this->portal('approvals'))->assertOk()->assertSee('Leave requests');
        $this->get($this->portal('setup/classes'))->assertOk()->assertSee('aria-label="School setup"', false);

        // A fee manager has families but not students: Families is their own menu item
        $fees = $this->actingAsRole($school, 'school_admin', ['permissions' => ['fees'], 'job_title' => 'Fee manager']);
        $menu = $this->menu($school, $fees);
        $this->assertContains('Families', $menu);
        $this->assertNotContains('Students', $menu);
        $this->assertSame('Fee manager', $fees->roleLabel());
    }

    public function test_ready_admin_jobs_and_switched_off_modules(): void
    {
        $school = $this->newSchool();
        $this->actingAsRole($school, 'principal');

        $this->get($this->portal('access/admins/create'))->assertOk()->assertSee('Fee manager')->assertSee('Not available: Timetable');

        $this->post($this->portal('access/admins'), [
            'name' => 'Sadia', 'email' => 'sadia@greenfield.test', 'password' => 'secret-pass-1',
            'job_title' => 'Fee manager', 'permissions' => ['fees', 'reports'],
        ])->assertRedirect();
        $sadia = User::withoutGlobalScopes()->where('email', 'sadia@greenfield.test')->sole();
        $this->assertSame('Fee manager', $sadia->roleLabel());
        $this->assertSame(['fees', 'reports'], $sadia->permissions);
        $this->get($this->portal('access'))->assertSee('Fee manager');

        // Timetable is off, so it can't be given
        $this->post($this->portal('access/admins'), [
            'name' => 'Ali', 'email' => 'ali@greenfield.test', 'password' => 'secret-pass-1', 'permissions' => ['timetable'],
        ])->assertSessionHasErrors('permissions.0');
    }
}
