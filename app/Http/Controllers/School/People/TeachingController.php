<?php

namespace App\Http\Controllers\School\People;

use App\Http\Controllers\Controller;
use App\Models\Section;
use App\Models\Staff;
use App\Models\TeachingAssignment;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Who teaches what: for each section, its class teacher and a teacher for each subject of the class.
 * A teacher then sees that section for attendance, diary and marks, limited to their subjects,
 * whether or not the school uses the timetable.
 */
class TeachingController extends Controller
{
    public function index(Request $request): View
    {
        $sections = Section::query()->with('schoolClass.subjects')->get()
            ->sortBy(fn ($s) => [$s->schoolClass?->sort_order, $s->name])->values();
        $section = $sections->firstWhere('id', $request->integer('section')) ?? $sections->first();
        $assignments = TeachingAssignment::query()->whereNotNull('subject_id')->get();

        return view('school.staff.teaching', [
            'sections' => $sections,
            'section' => $section,
            'current' => $section ? $assignments->where('section_id', $section->id)->pluck('staff_id', 'subject_id') : collect(),
            // How many subjects of each section have a teacher (class teacher covers every subject)
            'done' => $sections->mapWithKeys(fn ($s) => [$s->id => $s->class_teacher_id ? $s->schoolClass?->subjects->count() : $assignments->where('section_id', $s->id)->count()]),
            'teachers' => Staff::query()->active()->orderBy('name')->get()->mapWithKeys(fn ($s) => [$s->id => $s->name.($s->designation ? ', '.$s->designation : '')]),
        ]);
    }

    public function update(Request $request, Section $section): RedirectResponse
    {
        $schoolId = current_school()->id;
        $subjectIds = $section->schoolClass?->subjects()->pluck('subjects.id')->map(fn ($id) => (int) $id)->all() ?? [];
        $data = $request->validate([
            'class_teacher_id' => ['nullable', Rule::exists('staff', 'id')->where('school_id', $schoolId)],
            'teacher' => ['array'],
            'teacher.*' => ['nullable', Rule::exists('staff', 'id')->where('school_id', $schoolId)],
        ]);

        DB::transaction(function () use ($section, $data, $subjectIds) {
            $section->update(['class_teacher_id' => $data['class_teacher_id'] ?? null]);
            TeachingAssignment::query()->where('section_id', $section->id)->whereNotNull('subject_id')->delete();
            foreach ($data['teacher'] ?? [] as $subjectId => $staffId) {
                if ($staffId && in_array((int) $subjectId, $subjectIds, true)) {
                    TeachingAssignment::create(['staff_id' => $staffId, 'section_id' => $section->id, 'subject_id' => $subjectId]);
                }
            }
        });
        Activity::log('staff.teaching', 'Updated who teaches '.$section->label());

        $next = Section::query()->with('schoolClass')->get()->sortBy(fn ($s) => [$s->schoolClass?->sort_order, $s->name])->values();
        $i = $next->search(fn ($s) => $s->id === $section->id);
        $following = $i !== false ? $next->get($i + 1) : null;

        return redirect()->route('school.staff.teaching', ['section' => $following?->id ?? $section->id])
            ->with('success', 'Teachers saved for '.$section->label().'.'.($following ? ' Now '.$following->label().'.' : ''));
    }
}
