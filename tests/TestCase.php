<?php

namespace Tests;

use App\Models\Plan;
use App\Models\PlatformUser;
use App\Models\School;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Staff;
use App\Models\User;
use App\Services\SchoolProvisioner;
use App\Support\DatabaseStatus;
use App\Support\EnvFile;
use App\Support\SchoolFeatures;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Both remember things for the rest of the request; tests share one process.
        DatabaseStatus::forget();
        Setting::flushMemory();

        // Integration settings write to .env: give every test its own copy so the real file is never touched.
        $this->envFile = tempnam(sys_get_temp_dir(), 'skooline-env');
        copy(base_path('.env.example'), $this->envFile);
        EnvFile::usePath($this->envFile);

        $this->withoutVite();
    }

    protected string $envFile;

    protected function tearDown(): void
    {
        EnvFile::usePath(null);
        @unlink($this->envFile);

        parent::tearDown();
    }

    protected function superAdmin(array $attributes = []): PlatformUser
    {
        return PlatformUser::factory()->create($attributes + ['role' => 'super_admin']);
    }

    protected function createSchool(string $slug = 'greenfield', ?Plan $plan = null, array $billing = ['mode' => 'trial'], string $adminEmail = 'admin@greenfield.test'): School
    {
        $school = app(SchoolProvisioner::class)->create(
            school: ['name' => ucfirst($slug).' School', 'slug' => $slug],
            plan: $plan ?? Plan::factory()->create(),
            admin: ['name' => 'School Admin', 'email' => $adminEmail, 'password' => 'secret-pass-1'],
            billing: $billing,
        );
        // Tests of optional features expect them on; FeaturesTest checks the defaults.
        SchoolFeatures::save($school, array_keys(SchoolFeatures::OPTIONAL));

        return $school->fresh();
    }

    /** A school whose plan includes every module. */
    protected function fullSchool(string $slug = 'greenfield'): School
    {
        return $this->createSchool($slug, Plan::factory()->create(['modules' => array_keys(config('skooline.modules')), 'max_students' => null]), adminEmail: "admin@{$slug}.test");
    }

    /**
     * Office jobs that used to be roles, as a school admin with modules (the same move as the
     * 2026_12_01 migration). Lets tests say "accountant" and get the admin a principal would make.
     */
    protected const OFFICE_ROLES = [
        'vice_principal' => ['attendance', 'timetable', 'homework', 'exams', 'announcements', 'discipline', 'observations', 'reports'],
        'accountant' => ['fees', 'expenses', 'reports'],
        'receptionist' => ['admissions', 'students', 'front_office', 'certificates'],
        'staff' => [],
    ];

    /**
     * Signs in a portal user of the school: the principal made with the school by default ("admin" is
     * kept as a name for it), a teacher, a parent, or a school admin for an office job / list of modules.
     */
    protected function actingAsRole(School $school, string $role = 'admin', array $attributes = []): User
    {
        if (isset(self::OFFICE_ROLES[$role])) {
            [$role, $attributes] = ['school_admin', $attributes + ['permissions' => self::OFFICE_ROLES[$role]]];
        }

        $user = in_array($role, ['admin', 'principal'], true) && $attributes === []
            ? User::withoutGlobalScopes()->where('school_id', $school->id)->where('role', 'principal')->orderBy('id')->firstOrFail()
            : $school->run(fn () => User::create($attributes + [
                'name' => ucfirst($role).' User', 'email' => $role.uniqid().'@'.$school->slug.'.test', 'password' => 'secret-pass-1',
                'role' => $role === 'school_admin' ? 'admin' : $role,
            ]));

        $this->actingAs($user, 'school');

        return $user;
    }

    /** Signs in a teacher who is class teacher of the given sections. */
    protected function actingAsTeacherOf(School $school, Section ...$sections): User
    {
        $user = $this->actingAsRole($school, 'teacher');
        $school->run(function () use ($user, $sections) {
            $staff = Staff::create(['name' => $user->name, 'user_id' => $user->id]);
            foreach ($sections as $section) {
                $section->update(['class_teacher_id' => $staff->id]);
            }
        });

        return $user;
    }

    /** Signs in a school admin who has only the given modules. */
    protected function actingAsAdmin(School $school, array $modules): User
    {
        return $this->actingAsRole($school, 'school_admin', ['permissions' => $modules]);
    }

    /** URL inside a school portal; also resets the current school like a fresh request. */
    protected function portal(string $path = '', string $slug = 'greenfield'): string
    {
        $this->forgetCurrentSchool();

        return $this->schoolUrl($slug, $path);
    }

    protected function schoolUrl(string $slug, string $path = ''): string
    {
        return "http://localhost/{$slug}".($path !== '' ? '/'.ltrim($path, '/') : '');
    }

    /** Each test request starts with no current school, like a fresh PHP request. */
    protected function forgetCurrentSchool(): void
    {
        app(CurrentSchool::class)->set(null);
    }
}
