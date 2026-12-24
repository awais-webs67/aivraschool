<?php

namespace App\Http\Controllers\School\Setup;

use App\Http\Controllers\Controller;
use App\Support\Activity;
use App\Support\SchoolFeatures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** School setup → Features: the principal chooses which optional parts the school uses. */
class FeatureController extends Controller
{
    /** The core of Skooline: always on when the plan has it. [name, what it covers, plan module] */
    public const CORE = [
        ['Admissions', 'Enquiries and new admissions', 'admissions'],
        ['Students & families', 'Student records, families, promotion, parent logins', 'students'],
        ['Attendance', 'Student and staff attendance', 'attendance'],
        ['Diary & homework', 'Homework, class notes and lesson plans', 'homework'],
        ['Announcements & messages', 'Notices, and messages between parents and teachers', 'communication'],
        ['Fees', 'Fee structure, vouchers, collection and defaulters', 'fees'],
        ['Expenses', 'School expenses with receipts', 'fees'],
        ['Reports', 'Reports for every part of the school', 'reports'],
        ['Staff', 'Staff records, teacher logins and leave', null],
    ];

    public function edit(): View
    {
        $school = current_school();

        return view('school.setup.features', [
            'school' => $school,
            'enabled' => SchoolFeatures::enabled($school),
            'inPlan' => fn (?string $module) => $module === null || $school->hasModule($module),
            'planModule' => ['exams' => 'exams', 'timetable' => 'timetable', 'question_papers' => 'exams', 'certificates' => 'certificates', 'ai' => 'ai'],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'features' => ['array'],
            'features.*' => [Rule::in(array_keys(SchoolFeatures::OPTIONAL))],
        ]);
        $features = $data['features'] ?? [];
        if (in_array('question_papers', $features, true) && ! in_array('exams', $features, true)) {
            $features[] = 'exams';
        }
        SchoolFeatures::save(current_school(), $features);
        Activity::log('settings.features', 'Changed the features the school uses: '.(collect($features)->map(fn ($f) => SchoolFeatures::OPTIONAL[$f][0])->join(', ') ?: 'core only'));

        return back()->with('success', 'Saved. The menu now shows only what your school uses.');
    }
}
