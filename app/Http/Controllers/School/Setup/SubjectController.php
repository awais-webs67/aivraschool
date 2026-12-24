<?php

namespace App\Http\Controllers\School\Setup;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubjectController extends Controller
{
    public function index(): View
    {
        return view('school.setup.subjects', [
            'subjects' => Subject::query()->orderBy('name')->with('classes')->get(),
            'classes' => SchoolClass::query()->ordered()->with('subjects:id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $subject = Subject::create($data);
        $subject->classes()->sync($data['class_ids'] ?? []);

        return back()->with('success', "{$subject->name} added.");
    }

    public function update(Request $request, Subject $subject): RedirectResponse
    {
        $data = $this->validated($request, $subject);

        $subject->update($data);
        $subject->classes()->sync($data['class_ids'] ?? []);

        return back()->with('success', "{$subject->name} updated.");
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        $subject->delete();

        return back()->with('success', "{$subject->name} deleted.");
    }

    /**
     * One click: add the common subjects and link them to each class by its level
     * (pre-primary, 1–3, 4–5, 6–8, 9–10, 11–12). Classes that already have subjects are left as they are.
     */
    public function addStandard(): RedirectResponse
    {
        $added = $linked = 0;

        DB::transaction(function () use (&$added, &$linked) {
            $byName = Subject::query()->get()->keyBy(fn ($s) => mb_strtolower($s->name));
            foreach (Subject::STANDARD as $name) {
                if (! isset($byName[mb_strtolower($name)])) {
                    $byName[mb_strtolower($name)] = Subject::create(['name' => $name, 'type' => 'theory']);
                    $added++;
                }
            }
            foreach (SchoolClass::query()->withCount('subjects')->get() as $class) {
                if ($class->subjects_count > 0) {
                    continue;
                }
                $ids = collect(Subject::standardFor($class->name))->map(fn ($n) => $byName[mb_strtolower($n)]?->id)->filter()->all();
                $class->subjects()->sync($ids);
                $linked++;
            }
        });

        $msg = $added ? "{$added} subjects added." : 'All common subjects already exist.';

        return back()->with('success', $msg.($linked ? " Linked to {$linked} classes by level: check the grid and untick what a class doesn't study." : ''));
    }

    /** The class × subject grid: which subjects each class studies, saved in one go. */
    public function saveGrid(Request $request): RedirectResponse
    {
        $schoolId = current_school()->id;
        $data = $request->validate([
            'grid' => ['array'],
            'grid.*' => ['array'],
            'grid.*.*' => ['integer', Rule::exists('subjects', 'id')->where('school_id', $schoolId)],
        ]);

        DB::transaction(function () use ($data) {
            foreach (SchoolClass::query()->get() as $class) {
                $class->subjects()->sync($data['grid'][$class->id] ?? []);
            }
        });
        Activity::log('settings.subjects', 'Updated the subjects of each class');

        return back()->with('success', 'Subjects of each class saved.');
    }

    protected function validated(Request $request, ?Subject $subject = null): array
    {
        $schoolId = current_school()->id;

        return $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('subjects')->where('school_id', $schoolId)->ignore($subject?->id)],
            'code' => ['nullable', 'string', 'max:20'],
            'type' => ['required', Rule::in(array_keys(Subject::TYPES))],
            'class_ids' => ['array'],
            'class_ids.*' => ['integer', Rule::exists('classes', 'id')->where('school_id', $schoolId)],
        ]);
    }
}
