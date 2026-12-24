<?php

namespace App\Support;

use App\Http\Controllers\School\ApprovalController;
use App\Models\Conversation;
use App\Models\QuestionPaper;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * The school portal sidebar. An item shows when its page exists, the user's role may open it
 * and the school's plan includes it. Plan modules without a page yet are listed as "coming next".
 */
class SchoolMenu
{
    /**
     * The work areas of the school portal. Each person sees only the items they can open
     * (SchoolAccess), so a fees admin sees Fees and nothing else, a teacher their class work.
     * section => [route, active pattern, icon, label, ability, plan module]
     */
    public const ITEMS = [
        '' => [
            ['school.dashboard', 'school.dashboard', 'home', 'Home', 'staff.self', null],
            ['school.parent.home', 'school.parent.*', 'home', 'My children', 'parent', null],
            ['school.messages.index', 'school.messages.*', 'messages', 'Messages', 'messages', 'communication'],
            ['school.approvals', 'school.approvals*', 'approvals', 'Approvals', 'approvals', null],
            ['school.ai.index', 'school.ai.*', 'sparkles', 'AI assistant', 'setup', 'ai'],
        ],
        'Students' => [
            ['school.enquiries.index', 'school.enquiries.*', 'user-plus', 'Admissions', 'admissions', 'admissions'],
            ['school.students.index', 'school.students.*', 'students', 'Students', 'students.view', 'students'],
            ['school.families.index', 'school.families.*', 'family', 'Families', 'families', 'students'],
        ],
        'Daily work' => [
            ['school.attendance.index', 'school.attendance.*', 'attendance', 'Attendance', 'attendance.take', 'attendance'],
            ['school.homework.index', 'school.homework.*', 'diary', 'Diary & homework', 'homework', 'homework'],
            ['school.timetable.index', 'school.timetable.*', 'timetable', 'Timetable', 'timetable.view', 'timetable'],
            ['school.notices.index', 'school.notices.*', 'megaphone', 'Announcements', 'notices.read', 'communication'],
        ],
        'Results & money' => [
            ['school.exams.index', 'school.exams.*', 'academic-cap', 'Exams & results', 'marks.enter', 'exams'],
            ['school.papers.index', 'school.papers.*', 'exam', 'Question papers', 'papers', 'exams'],
            ['school.fees.index', 'school.fees.*', 'wallet', 'Fees', 'fees.manage', 'fees'],
            ['school.expenses.index', 'school.expenses.*', 'receipt', 'Expenses', 'expenses', 'fees'],
            ['school.reports.index', 'school.reports.*', 'chart', 'Reports', 'reports', 'reports'],
        ],
        'Office' => [
            ['school.staff.index', 'school.staff.*', 'staff', 'Staff', 'staff.manage', null],
            ['school.discipline.index', 'school.discipline.*', 'discipline', 'Discipline', 'discipline', null],
            ['school.observations.index', 'school.observations.*', 'eye', 'Class observations', 'observations', null],
            ['school.certificates.index', 'school.certificates.*', 'award', 'Certificates & ID cards', 'certificates', 'certificates'],
            ['school.visitors.index', 'school.visitors.*', 'front-desk', 'Front office', 'front_office', null],
        ],
        'Settings' => [
            ['school.setup.profile', 'school.setup.profile*', 'building', 'School profile', 'setup', null],
            ['school.setup.sessions', 'school.setup.sessions*', 'calendar-range', 'Academic sessions', 'setup', null],
            ['school.setup.classes', 'school.setup.classes*', 'layers', 'Classes & sections', 'setup', null],
            ['school.setup.subjects', 'school.setup.subjects*', 'book-open', 'Subjects', 'setup', null],
            ['school.access.index', 'school.access.*', 'key', 'Admins & access', 'access.manage', null],
        ],
    ];

    /** The person's own items, in the account menu: [route, icon, label, ability]. */
    public const ACCOUNT = [
        ['school.account', 'user-circle', 'My account', null],
        ['school.leave.index', 'calendar-range', 'My leave', 'leave.request'],
        ['school.billing', 'credit-card', 'Billing', 'setup'],
        ['school.support.index', 'chat', 'Help & support', 'setup'],
    ];

    /** @return list<array{route: string, icon: string, label: string}> */
    public static function account(User $user): array
    {
        return collect(self::ACCOUNT)
            ->filter(fn ($i) => Route::has($i[0]) && ($i[3] === null || $user->allows($i[3])) && ! ($i[0] === 'school.leave.index' && $user->isPrincipal()))
            ->map(fn ($i) => ['route' => $i[0], 'icon' => $i[1], 'label' => $i[2]])->values()->all();
    }

    /** @return array<string, list<array{route: string, active: string, icon: string, label: string}>> */
    public static function for(User $user, School $school): array
    {
        $menu = [];

        foreach (self::ITEMS as $section => $items) {
            foreach ($items as [$route, $active, $icon, $label, $ability, $module]) {
                $visible = Route::has($route)
                    && ($ability === null || $user->allows($ability))
                    && ($module === null || $school->hasModule($module))
                    && ($route !== 'school.ai.index' || $school->aiMonthlyLimit() > 0);

                if ($visible) {
                    $count = match ($route) {
                        'school.approvals' => ApprovalController::waiting(),
                        'school.papers.index' => $user->allows('papers.approve') ? QuestionPaper::query()->where('status', 'submitted')->count() : 0,
                        'school.messages.index' => $user->isPrincipal() ? 0 : array_sum(Conversation::unreadCounts($user)), // the principal only reads them
                        default => 0,
                    };
                    $menu[$section][] = compact('route', 'active', 'icon', 'label', 'count');
                }
            }
        }

        return $menu;
    }
}
