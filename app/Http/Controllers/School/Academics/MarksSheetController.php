<?php

namespace App\Http\Controllers\School\Academics;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamQuestionMark;
use App\Models\ExamSubject;
use App\Models\Section;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The class award list: every student and every paper of one section on one sheet, the way a
 * class teacher enters a primary class's marks. "A" means absent. A subject teacher gets only
 * their subjects. Papers marked question by question are shown but filled from that sheet.
 */
class MarksSheetController extends Controller
{
    public function edit(Request $request, Exam $exam, Section $section): View
    {
        $papers = $this->papers($request, $exam, $section);
        $marks = ExamMark::query()->whereIn('exam_subject_id', $papers->pluck('id'))->get()
            ->keyBy(fn ($m) => $m->exam_subject_id.'-'.$m->student_id);

        return view('school.exams.sheet', [
            'exam' => $exam,
            'section' => $section->load('schoolClass'),
            'papers' => $papers,
            'students' => $section->students()->active()->orderByRaw('CAST(roll_no AS UNSIGNED), roll_no')->orderBy('name')->get(),
            'values' => $marks->map(fn ($m) => $m->is_absent ? 'A' : ($m->marks === null ? '' : rtrim(rtrim(number_format((float) $m->marks, 2, '.', ''), '0'), '.'))),
            'byQuestion' => $this->byQuestion($papers),
            'locked' => $exam->is_locked,
        ]);
    }

    public function update(Request $request, Exam $exam, Section $section): RedirectResponse
    {
        $papers = $this->papers($request, $exam, $section);
        abort_if($exam->is_locked, 403, 'Marks of this exam are locked.');
        $request->validate(['cell' => ['array'], 'cell.*' => ['array'], 'cell.*.*' => ['nullable', 'string', 'max:10']]);

        $studentIds = $section->students()->active()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $byQuestion = $this->byQuestion($papers);
        $changes = [];
        $errors = [];
        foreach ($papers as $paper) {
            if ($paper->question_paper_id) {
                continue;
            }
            foreach ($studentIds as $studentId) {
                if (isset($byQuestion[$paper->id.'-'.$studentId])) {
                    continue;
                }
                $raw = strtoupper(trim((string) $request->input("cell.{$paper->id}.{$studentId}", '')));
                if ($raw === '') {
                    $changes[] = [$paper, $studentId, null, false];
                } elseif (in_array($raw, ['A', 'AB', 'ABS'], true)) {
                    $changes[] = [$paper, $studentId, null, true];
                } elseif (is_numeric($raw) && (float) $raw >= 0 && (float) $raw <= (float) $paper->max_marks) {
                    $changes[] = [$paper, $studentId, round((float) $raw, 2), false];
                } else {
                    $errors["cell.{$paper->id}.{$studentId}"] = "{$paper->subject?->name}: enter 0 to ".(float) $paper->max_marks.', or A for absent.';
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors + ['sheet' => count($errors).' '.str('mark')->plural(count($errors)).' to check, highlighted in red. Nothing was saved.']);
        }

        $userId = $request->user('school')->id;
        $saved = 0;
        DB::transaction(function () use ($changes, $userId, &$saved) {
            foreach ($changes as [$paper, $studentId, $value, $absent]) {
                $mark = ExamMark::query()->where('exam_subject_id', $paper->id)->where('student_id', $studentId)->first();
                if ($value === null && ! $absent) {
                    // Cleared: keep a written remark, drop the rest
                    $mark && filled($mark->remarks) ? $mark->update(['marks' => null, 'is_absent' => false]) : $mark?->delete();

                    continue;
                }
                ExamMark::updateOrCreate(['exam_subject_id' => $paper->id, 'student_id' => $studentId], [
                    'marks' => $value, 'is_absent' => $absent, 'entered_by' => $userId,
                ]);
                $saved++;
            }
        });
        Activity::log('exam.marks', "Entered the marks sheet of {$section->label()} for {$exam->name}");

        return redirect()->route('school.exams.sheet', [$exam, $section])->with('success', "Marks saved for {$section->label()}: {$saved} filled.");
    }

    /** The section's papers in this exam that this user may enter, by subject name. */
    protected function papers(Request $request, Exam $exam, Section $section): Collection
    {
        $user = $request->user('school');
        $ids = $user->teachingSectionIds();
        abort_if($ids !== null && ! in_array($section->id, $ids, true), 403, 'This is not one of your classes.');
        $subjects = $user->teachingSubjectIds($section->id);

        $papers = ExamSubject::query()->with('subject')->where('exam_id', $exam->id)->where('class_id', $section->class_id)->get()
            ->when($subjects !== null, fn ($c) => $c->filter(fn ($p) => in_array((int) $p->subject_id, $subjects, true)))
            ->sortBy(fn ($p) => $p->subject?->name)->values();
        abort_if($papers->isEmpty(), 404);

        return $papers;
    }

    /** "paper-student" pairs marked question by question. */
    protected function byQuestion(Collection $papers): Collection
    {
        return ExamQuestionMark::query()->whereIn('exam_subject_id', $papers->pluck('id'))->select('exam_subject_id', 'student_id')->distinct()->get()
            ->mapWithKeys(fn ($r) => [$r->exam_subject_id.'-'.$r->student_id => true]);
    }
}
