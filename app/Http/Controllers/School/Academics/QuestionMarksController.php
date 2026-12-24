<?php

namespace App\Http\Controllers\School\Academics;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamQuestionMark;
use App\Models\ExamSubject;
use App\Models\QuestionPaper;
use App\Models\Section;
use App\Models\Student;
use App\Services\School\QuestionMarking;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Marks entered question by question, for exam papers set from an approved question paper.
 * The total of each student goes into the normal marks (results, report cards); the question
 * marks feed the question and chapter analysis.
 */
class QuestionMarksController extends Controller
{
    public function __construct(protected QuestionMarking $marking) {}

    public function edit(Request $request, Exam $exam, ExamSubject $paper, Section $section): View|RedirectResponse
    {
        $questionPaper = $this->authorizeSheet($request, $exam, $paper, $section);
        if (! $questionPaper instanceof QuestionPaper) {
            return $questionPaper;
        }

        $students = $this->students($section);
        $saved = ExamQuestionMark::query()->where('exam_subject_id', $paper->id)->whereIn('student_id', $students->pluck('id'))->get()->groupBy('student_id');
        $marks = ExamMark::query()->where('exam_subject_id', $paper->id)->get()->keyBy('student_id');
        $sheet = $this->marking->sheet($questionPaper);
        $keys = $this->marking->keys($questionPaper);

        // The letters each student chose, written back in the order of the set they sat.
        $letters = [];
        foreach ($students as $s) {
            $set = $marks[$s->id]?->paper_set ?? 'A';
            $mine = ($saved[$s->id] ?? collect())->keyBy('paper_question_id');
            foreach ($sheet as $part) {
                if (! $part['letters'] || $mine->isEmpty()) {
                    continue;
                }
                $letters[$s->id][$part['section']->id] = collect($keys[$set][$part['section']->id] ?? $keys['A'][$part['section']->id])
                    ->map(function ($k) use ($mine) {
                        $chosen = $mine[$k['id']]->chosen ?? null;
                        $pos = $chosen === null ? false : array_search($chosen, $k['map'], true);

                        return $pos === false ? '-' : chr(97 + $pos);
                    })->join('');
            }
        }

        return view('school.exams.question-marks', [
            'exam' => $exam, 'paper' => $paper->load('subject'), 'section' => $section->load('schoolClass'),
            'questionPaper' => $questionPaper, 'students' => $students, 'sheet' => $sheet, 'keys' => $keys,
            'saved' => $saved->map(fn ($rows) => $rows->pluck('marks', 'paper_question_id')->map(fn ($m) => $m === null ? null : (float) $m)),
            'letters' => $letters, 'marks' => $marks, 'locked' => $exam->is_locked,
            'sets' => max(1, (int) $questionPaper->layout()['sets']),
        ]);
    }

    public function update(Request $request, Exam $exam, ExamSubject $paper, Section $section): RedirectResponse
    {
        $questionPaper = $this->authorizeSheet($request, $exam, $paper, $section);
        if (! $questionPaper instanceof QuestionPaper) {
            return $questionPaper;
        }
        abort_if($exam->is_locked, 403, 'Marks of this exam are locked.');

        $data = $request->validate([
            'set' => ['array'], 'set.*' => ['nullable', 'in:A,B,C'],
            'absent' => ['array'],
            'letters' => ['array'], 'letters.*' => ['array'], 'letters.*.*' => ['nullable', 'string', 'max:300'],
            'q' => ['array'], 'q.*' => ['array'], 'q.*.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'remarks' => ['array'], 'remarks.*' => ['nullable', 'string', 'max:150'],
        ]);

        $students = $this->students($section);
        $sheet = $this->marking->sheet($questionPaper);
        $keys = $this->marking->keys($questionPaper);
        $sets = max(1, (int) $questionPaper->layout()['sets']);
        $questions = collect($sheet)->flatMap(fn ($p) => $p['questions'])->keyBy('id');
        $errors = [];
        $rows = [];

        foreach ($students as $s) {
            $who = ($s->roll_no ? $s->roll_no.'. ' : '').$s->name;
            $set = $sets > 1 ? ($data['set'][$s->id] ?? 'A') : 'A';
            if (! isset($keys[$set])) {
                $errors[] = "{$who}: this paper has no set {$set}.";

                continue;
            }
            $remarks = $data['remarks'][$s->id] ?? null;
            if (isset($data['absent'][$s->id])) {
                $rows[$s->id] = ['absent' => true, 'set' => $set, 'remarks' => $remarks, 'questions' => []];

                continue;
            }

            $entries = []; // question id => [marks, chosen]
            foreach ($sheet as $part) {
                $sectionId = $part['section']->id;
                if ($part['letters']) {
                    $text = trim((string) ($data['letters'][$s->id][$sectionId] ?? ''));
                    if ($text === '') {
                        continue;
                    }
                    $key = $keys[$set][$sectionId];
                    try {
                        $chosen = $this->marking->parseLetters($text, count($key));
                    } catch (\InvalidArgumentException $e) {
                        $errors[] = "{$who}, {$part['section']->title}: the answers {$e->getMessage()}.";

                        continue;
                    }
                    foreach ($key as $i => $k) {
                        $pos = $chosen[$i] ?? null;
                        if ($pos !== null && ! isset($k['map'][$pos])) {
                            $errors[] = "{$who}: question ".($i + 1)." of {$part['section']->title} has no option ".chr(97 + $pos).'.';

                            continue 2;
                        }
                        $original = $pos === null ? null : $k['map'][$pos];
                        $entries[$k['id']] = [$original !== null && $original === $k['right'] ? $k['marks'] : 0.0, $original];
                    }
                } else {
                    foreach ($part['questions'] as $q) {
                        $value = $data['q'][$s->id][$q['id']] ?? null;
                        if ($value === null || $value === '') {
                            continue;
                        }
                        if ((float) $value > $q['marks']) {
                            $errors[] = "{$who}: Q{$q['number']} is out of {$q['marks']}, not {$value}.";

                            continue;
                        }
                        $entries[$q['id']] = [(float) $value, null];
                    }
                }
            }

            if ($entries === [] && blank($remarks)) {
                $rows[$s->id] = null; // nothing entered: clear the row

                continue;
            }
            $total = $this->marking->total($questionPaper, array_map(fn ($e) => $e[0], $entries));
            if ($total > (float) $paper->max_marks) {
                $errors[] = "{$who}: total {$total} is more than the paper's ".(float) $paper->max_marks.' marks.';

                continue;
            }
            $rows[$s->id] = ['absent' => false, 'set' => $set, 'remarks' => $remarks, 'questions' => $entries, 'total' => $entries === [] ? null : $total];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['marks' => $errors])->redirectTo(url()->previous());
        }

        $userId = $request->user('school')->id;
        $saved = 0;
        DB::transaction(function () use ($rows, $paper, $userId, $sets, &$saved) {
            foreach ($rows as $studentId => $row) {
                ExamQuestionMark::query()->where('exam_subject_id', $paper->id)->where('student_id', $studentId)->delete();
                if ($row === null) {
                    ExamMark::query()->where('exam_subject_id', $paper->id)->where('student_id', $studentId)->delete();

                    continue;
                }
                $now = now();
                $insert = [];
                foreach ($row['questions'] as $questionId => [$marks, $chosen]) {
                    $insert[] = ['school_id' => $paper->school_id, 'exam_subject_id' => $paper->id, 'student_id' => $studentId, 'paper_question_id' => $questionId,
                        'marks' => $marks, 'chosen' => $chosen, 'created_at' => $now, 'updated_at' => $now];
                }
                foreach (array_chunk($insert, 500) as $chunk) {
                    ExamQuestionMark::query()->insert($chunk);
                }
                ExamMark::updateOrCreate(['exam_subject_id' => $paper->id, 'student_id' => $studentId], [
                    'marks' => $row['absent'] ? null : $row['total'],
                    'is_absent' => $row['absent'],
                    'paper_set' => $sets > 1 ? $row['set'] : null,
                    'remarks' => $row['remarks'],
                    'entered_by' => $userId,
                ]);
                $saved++;
            }
        });

        Activity::log('exam.marks', "Entered {$paper->subject?->name} marks question by question for {$section->label()}, {$exam->name}");

        return redirect()->route('school.exams.question-marks', [$exam, $paper, $section])->with('success', "{$saved} students saved for {$section->label()}. Totals are in the result sheet.");
    }

    /** How each question and chapter went: average, full marks, and the options students chose. */
    public function analysis(Request $request, Exam $exam, ExamSubject $paper): View
    {
        abort_unless($paper->exam_id === $exam->id && $paper->question_paper_id, 404);
        $questionPaper = QuestionPaper::query()->with('sections.questions')->findOrFail($paper->question_paper_id);
        $ids = $request->user('school')->teachingSectionIds();
        $sections = Section::query()->where('class_id', $paper->class_id)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->get();
        abort_if($sections->isEmpty(), 403, 'This is not one of your classes.');
        $section = $request->integer('section') ? $sections->firstWhere('id', $request->integer('section')) : null;

        $studentIds = Student::query()->whereIn('section_id', $section ? [$section->id] : $sections->pluck('id'))->pluck('id');
        $rows = ExamQuestionMark::query()->where('exam_subject_id', $paper->id)->whereIn('student_id', $studentIds)->get()->groupBy('paper_question_id');
        $sat = ExamQuestionMark::query()->where('exam_subject_id', $paper->id)->whereIn('student_id', $studentIds)->distinct()->count('student_id');

        $number = 0;
        $questions = collect();
        foreach ($questionPaper->sections as $s) {
            foreach ($s->questions as $q) {
                $got = $rows[$q->id] ?? collect();
                $max = (float) $q->marks;
                $avg = $got->isEmpty() ? null : (float) $got->avg('marks');
                $questions->push([
                    'q' => $q, 'number' => ++$number, 'section' => $s, 'answered' => $got->count(),
                    'avg' => $avg, 'percent' => $avg === null || $max <= 0 ? null : round($avg / $max * 100),
                    'full' => $got->filter(fn ($r) => (float) $r->marks >= $max)->count(),
                    'choices' => $q->type === 'mcq' ? $got->countBy(fn ($r) => $r->chosen ?? 'none')->all() : [],
                ]);
            }
        }

        $chapters = $questions->groupBy(fn ($r) => $r['q']->chapter ?: '—')->map(function (Collection $list, $chapter) {
            $got = $list->sum(fn ($r) => $r['avg'] === null ? 0 : $r['avg']);
            $max = $list->filter(fn ($r) => $r['avg'] !== null)->sum(fn ($r) => (float) $r['q']->marks);

            return ['chapter' => $chapter, 'questions' => $list->count(), 'percent' => $max > 0 ? round($got / $max * 100) : null];
        })->sortBy(fn ($c) => $c['percent'] ?? 101)->values();

        return view('school.exams.question-analysis', compact('exam', 'paper', 'questionPaper', 'questions', 'chapters', 'sections', 'section', 'sat') + ['paper' => $paper->load('subject', 'schoolClass')]);
    }

    /**
     * Same checks as the marks sheet, plus: the exam paper must come from an approved question paper.
     */
    protected function authorizeSheet(Request $request, Exam $exam, ExamSubject $paper, Section $section): QuestionPaper|RedirectResponse
    {
        abort_unless($paper->exam_id === $exam->id && $paper->class_id === $section->class_id, 404);
        $ids = $request->user('school')->teachingSectionIds();
        abort_if($ids !== null && ! in_array($section->id, $ids, true), 403, 'This is not one of your classes.');
        $subjects = $request->user('school')->teachingSubjectIds($section->id);
        abort_if($subjects !== null && ! in_array((int) $paper->subject_id, $subjects, true), 403, 'You don\'t teach this subject in this class.');
        abort_unless($paper->question_paper_id, 404);

        $questionPaper = QuestionPaper::query()->with('sections.questions')->find($paper->question_paper_id);
        if (! $questionPaper || $questionPaper->status !== 'approved') {
            return redirect()->route('school.exams.marks', [$exam, $paper, $section])
                ->with('error', 'The question paper was reopened for changes. Enter totals here, or wait until it is approved again.');
        }

        return $questionPaper;
    }

    protected function students(Section $section): Collection
    {
        return $section->students()->active()->orderByRaw('CAST(roll_no AS UNSIGNED), roll_no')->orderBy('name')->get();
    }
}
