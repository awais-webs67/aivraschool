<?php

namespace App\Support;

use App\Models\User;

/**
 * Who can do what inside a school portal (the AivraSol architecture):
 *
 * - the principal (owner) can do everything their school's plan includes;
 * - a school admin can use only the modules the principal gave them (User::PERMISSIONS);
 * - a teacher works with their own classes;
 * - a parent sees their own children.
 *
 * Each ability names the admin module that opens it, whether teachers have it, and the plan module it needs.
 * Routes use the middleware "school.can:<ability>", views use $user->allows('<ability>').
 */
class SchoolAccess
{
    /** ability => [admin modules that open it (null = principal only, [] = every admin), teachers too?, plan module] */
    public const ABILITIES = [
        // Everyone who works at the school
        'staff.self' => [[], true, null],
        'notices.read' => [[], true, null],
        'leave.request' => [[], true, null],

        // Parents
        'parent' => ['parent', false, null],

        // Parent–teacher messages (the principal reads them; school admins don't take part)
        'messages' => [null, true, 'communication'],

        // The principal only
        'setup' => [null, false, null],
        'access.manage' => [null, false, null],

        'staff.manage' => [['staff'], false, null],
        'staff.attendance' => [['staff'], false, 'attendance'],
        'approvals' => [['staff'], false, null],
        'reports' => [['reports'], false, 'reports'],

        'students.view' => [['students', 'admissions'], true, 'students'],
        'students.manage' => [['students', 'admissions'], false, 'students'],
        'families' => [['students', 'fees'], false, 'students'],
        'admissions' => [['admissions'], false, 'admissions'],

        'attendance.take' => [['attendance'], true, 'attendance'],
        'attendance.all' => [['attendance'], false, 'attendance'],
        'homework' => [['homework'], true, 'homework'],
        'notices' => [['announcements'], true, 'communication'], // teachers post to their own classes only
        'timetable.view' => [['timetable'], true, 'timetable'],
        'timetable.manage' => [['timetable'], false, 'timetable'],
        'exams.manage' => [['exams'], false, 'exams'],
        'marks.enter' => [['exams'], true, 'exams'],
        'papers' => [['exams'], true, 'exams'],          // write question papers (teachers: their own classes)
        'papers.approve' => [['exams'], false, 'exams'], // see every paper sent for approval, approve or send back

        'fees.manage' => [['fees'], false, 'fees'],
        'expenses' => [['expenses'], false, 'fees'],

        'discipline' => [['discipline'], true, null],
        'observations' => [['observations'], false, null],
        'certificates' => [['certificates'], false, 'certificates'],
        'front_office' => [['front_office'], false, null],
    ];

    /** Abilities that belong to an optional feature (SchoolFeatures): off for everyone while it is off. */
    public const FEATURE = [
        'timetable.view' => 'timetable', 'timetable.manage' => 'timetable',
        'exams.manage' => 'exams', 'marks.enter' => 'exams',
        'papers' => 'question_papers', 'papers.approve' => 'question_papers',
        'discipline' => 'discipline', 'observations' => 'observations',
        'certificates' => 'certificates', 'front_office' => 'front_office',
    ];

    /** Abilities parents have besides their own portal. */
    private const PARENTS_ALSO = ['messages'];

    public static function allows(?User $user, string $ability): bool
    {
        $rule = self::ABILITIES[$ability] ?? null;
        if (! $user || ! $rule) {
            return false;
        }

        [$modules, $teachers, $planModule] = $rule;

        $role = match (true) {
            $user->isParent() => $modules === 'parent' || in_array($ability, self::PARENTS_ALSO, true),
            $user->isPrincipal() => $modules !== 'parent',
            $user->isTeacher() => $teachers,
            $user->role === 'admin' => is_array($modules) && ($modules === [] || array_intersect($modules, $user->permissions ?? []) !== []),
            default => false,
        };

        return $role
            && ($planModule === null || (bool) current_school()?->hasModule($planModule))
            && (! isset(self::FEATURE[$ability]) || SchoolFeatures::on(self::FEATURE[$ability]));
    }

    /** Ability needs a module the school's plan doesn't include (shown as "upgrade" instead of hidden). */
    public static function lockedByPlan(string $ability): bool
    {
        $module = self::ABILITIES[$ability][2] ?? null;

        return $module !== null && ! current_school()?->hasModule($module);
    }
}
