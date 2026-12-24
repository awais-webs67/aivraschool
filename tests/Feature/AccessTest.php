<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_principal_makes_a_fees_admin_who_sees_only_fees(): void
    {
        $school = $this->fullSchool();
        $this->actingAsRole($school);

        $this->get($this->portal('access'))->assertOk()->assertSee('No school admins yet');
        $this->post($this->portal('access/admins'), ['name' => 'Bilal', 'email' => 'Bilal@Greenfield.test', 'password' => 'short'])->assertSessionHasErrors('password');
        $this->post($this->portal('access/admins'), [
            'name' => 'Bilal', 'email' => 'Bilal@Greenfield.test', 'password' => 'fees-pass-1', 'permissions' => ['fees', 'reports', 'not-a-module'],
        ])->assertSessionHasErrors('permissions.2');
        $this->post($this->portal('access/admins'), [
            'name' => 'Bilal', 'email' => 'Bilal@Greenfield.test', 'password' => 'fees-pass-1', 'permissions' => ['fees', 'reports'],
        ])->assertRedirect($this->portal('access'));

        $bilal = User::withoutGlobalScopes()->where('email', 'bilal@greenfield.test')->firstOrFail();
        $this->assertSame('admin', $bilal->role);
        $this->assertSame(['fees', 'reports'], $bilal->permissions);
        $this->assertTrue(ActivityLog::query()->where('action', 'access.admin_created')->exists());
        $this->get($this->portal('access'))->assertSee('Bilal')->assertSee('Fees collection')->assertSee('Reports');

        // Bilal signs in: fees and reports open, everything else is closed and missing from his menu.
        $this->post($this->portal('logout'));
        $this->post($this->portal('login'), ['email' => 'bilal@greenfield.test', 'password' => 'fees-pass-1'])->assertRedirect();
        $this->get($this->portal('fees'))->assertOk();
        $this->get($this->portal('reports'))->assertOk();
        $this->get($this->portal('dashboard'))->assertOk()->assertSee('Fees')->assertDontSee('Admins &amp; access', false)->assertDontSee('href="'.url('greenfield/students').'"', false);
        foreach (['students', 'attendance', 'staff', 'access', 'setup/profile', 'billing', 'exams', 'enquiries'] as $page) {
            $this->get($this->portal($page))->assertForbidden();
        }
    }

    public function test_changes_apply_at_once_and_a_switched_off_admin_is_signed_out(): void
    {
        $school = $this->fullSchool();
        $admin = $this->actingAsAdmin($school, ['admissions']);
        $this->get($this->portal('enquiries'))->assertOk();

        $this->actingAsRole($school);
        $this->put($this->portal("access/admins/{$admin->id}"), ['name' => $admin->name, 'email' => $admin->email, 'permissions' => ['fees'], 'is_active' => 1])->assertRedirect();

        $this->actingAs($admin->fresh(), 'school');
        $this->get($this->portal('enquiries'))->assertForbidden();
        $this->get($this->portal('fees'))->assertOk();

        $this->actingAsRole($school);
        $this->put($this->portal("access/admins/{$admin->id}"), ['name' => $admin->name, 'email' => $admin->email, 'permissions' => ['fees'], 'is_active' => 0]);
        $this->actingAs($admin->fresh(), 'school');
        $this->get($this->portal('fees'))->assertRedirect($this->portal('login'));
    }

    public function test_only_the_principal_manages_access_and_only_admins_are_edited(): void
    {
        $school = $this->fullSchool();
        $principal = User::withoutGlobalScopes()->where('school_id', $school->id)->where('role', 'principal')->firstOrFail();

        $this->actingAsAdmin($school, array_keys(User::PERMISSIONS));
        $this->get($this->portal('access'))->assertForbidden();
        $this->actingAsRole($school, 'teacher');
        $this->get($this->portal('access'))->assertForbidden();

        $this->actingAsRole($school);
        $this->get($this->portal("access/admins/{$principal->id}/edit"))->assertNotFound();
        $teacher = $school->run(fn () => User::create(['name' => 'T', 'email' => 't@g.test', 'password' => 'x', 'role' => 'teacher']));
        $this->put($this->portal("access/admins/{$teacher->id}"), ['name' => 'T', 'email' => 't@g.test', 'permissions' => ['fees']])->assertNotFound();
        $this->assertSame('teacher', $teacher->fresh()->role);
    }

    public function test_modules_outside_the_plan_cannot_be_given_and_schools_stay_apart(): void
    {
        $school = $this->createSchool(plan: Plan::factory()->create(['modules' => ['students', 'attendance']]));
        $this->actingAsRole($school);

        $this->get($this->portal('access/admins/create'))->assertOk()->assertSee('Not available:')->assertSee('Fees collection')->assertDontSee('value="fees"', false);
        $this->post($this->portal('access/admins'), ['name' => 'A', 'email' => 'a@g.test', 'password' => 'abc-pass-12', 'permissions' => ['fees']])->assertSessionHasErrors('permissions.0');

        $other = $this->fullSchool('riverside');
        $theirs = $other->run(fn () => User::create(['name' => 'R', 'email' => 'r@r.test', 'password' => 'x', 'role' => 'admin', 'permissions' => []]));
        $this->get($this->portal("access/admins/{$theirs->id}/edit"))->assertNotFound();
    }
}
