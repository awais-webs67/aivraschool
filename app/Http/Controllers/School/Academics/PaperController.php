<?php

namespace App\Http\Controllers\School\Academics;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\PaperQuestion;
use App\Models\PaperSection;
use App\Models\QuestionPaper;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use App\Services\School\PaperPrinter;
use App\Services\School\QuestionMarking;
use App\Support\Activity;
use App\Support\RichText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Question papers: list, start a paper from a ready-made layout, the builder page, approval
 * (send, approve, send back, reopen), copy, and printing the paper and its answer key.
 */
class PaperController extends Controller
{
    /** Ready-made layouts to start from: name => [hint, section kinds]. */
    public const STARTERS = [
        'board' => ['Board style', 'Section A objective, B short questions, C long questions', ['objective', 'short', 'long']],
        'objective' => ['Objective test', 'Multiple choice only', ['objective']],
        'written' => ['Written test', 'Short and long questions', ['short', 'long']],
        'blank' => ['Blank', 'Add your own sections', []],
    ];

    public function index(Request $request): View
    {
        $user = $request->user('school');
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(QuestionPaper::STATUSES))],
            'class_id' => ['nullable', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $visible = QuestionPaper::query()->visibleTo($user);

        return view('school.papers.index', [
            'papers' => (clone $visible)->with('schoolClass', 'subject', 'author', 'exam')
                ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->when($filters['class_id'] ?? null, fn ($q, $id) => $q->where('class_id', $id))
                ->when($filters['subject_id'] ?? null, fn ($q, $id) => $q->where('subject_id', $id))
                ->when($filters['q'] ?? null, fn ($q, $t) => $q->where('title', 'like', "%{$t}%"))
                ->orderByRaw("case status when 'submitted' then 0 when 'returned' then 1 when 'draft' then 2 else 3 end")
                ->latest('updated_at')->paginate(25)->withQueryString(),
            'counts' => (clone $visible)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'filters' => $filters,
            'classes' => $this->classesFor($user),
            'subjects' => Subject::query()->orderBy('name')->get(),
            'exams' => Exam::query()->latest('starts_on')->latest('id')->limit(20)->get(),
            'canApprove' => $user->allows('papers.approve'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user('school');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'exam_id' => ['nullable', Rule::exists('exams', 'id')->where('school_id', current_school()->id)],
            'class_id' => ['required', Rule::in($this->classesFor($user)->pluck('id')->all())],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', current_school()->id)],
            'paper_date' => ['nullable', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:600'],
            'language' => ['required', Rule::in(array_keys(QuestionPaper::LANGUAGES))],
            'starter' => ['required', Rule::in(array_keys(self::STARTERS))],
        ], ['class_id.in' => 'Choose one of your classes.']);

        $this->ensureSubjectOfClass((int) $data['class_id'], (int) $data['subject_id']);

        $paper = DB::transaction(function () use ($data, $user) {
            $paper = QuestionPaper::create(collect($data)->except('starter')->all() + [
                'created_by' => $user->id,
                'updated_by' => $user->id,
                'instructions' => RichText::clean($data['language'] === 'ur'
                    ? '<p>تمام سوالات حل کریں، سوائے اس کے کہ کسی حصے میں کچھ اور لکھا ہو۔ صاف اور خوش خط لکھیں۔</p>'
                    : '<p>Attempt all questions unless a section says otherwise. Write clearly.</p>'),
            ]);
            foreach (self::STARTERS[$data['starter']][2] as $i => $kind) {
                $paper->sections()->create(['position' => $i, 'kind' => $kind] + PaperSection::starter($kind, $i, $data['language'] === 'ur'));
            }

            return $paper;
        });
        Activity::log('paper.created', "Started question paper \"{$paper->title}\" ({$paper->schoolClass?->name}, {$paper->subject?->name})", $paper);

        return redirect()->route('school.papers.edit', $paper);
    }

    /** The builder. */
    public function edit(Request $request, QuestionPaper $paper): View
    {
        $user = $request->user('school');
        abort_unless($paper->canView($user), 404);
        $paper->load('sections.questions', 'schoolClass', 'subject', 'exam', 'author', 'approver');

        return view('school.papers.edit', [
            'paper' => $paper,
            'canEdit' => $paper->canEdit($user),
            'examPaper' => ExamSubject::query()->with('exam')->where('question_paper_id', $paper->id)->withCount('marks')->latest('id')->first(),
            'canApprove' => $user->allows('papers.approve'),
            'isAuthor' => $paper->created_by === $user->id,
            'state' => PaperContentController::state($paper),
            'exams' => Exam::query()->latest('starts_on')->latest('id')->limit(20)->get(),
            'chapters' => PaperQuestion::query()->whereIn('question_paper_id', QuestionPaper::query()->where('subject_id', $paper->subject_id)->select('id'))
                ->whereNotNull('chapter')->distinct()->orderBy('chapter')->limit(100)->pluck('chapter'),
            'history' => ActivityLog::query()->where('school_id', $paper->school_id)->where('subject_type', 'QuestionPaper')->where('subject_id', $paper->id)->latest('id')->limit(12)->get(),
        ]);
    }

    /** Paper details and its print layout (saved as you type). */
    public function update(Request $request, QuestionPaper $paper): JsonResponse
    {
        $user = $request->user('school');
        $this->ensureEditable($paper, $user);

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'exam_id' => ['sometimes', 'nullable', Rule::exists('exams', 'id')->where('school_id', current_school()->id)],
            'paper_date' => ['sometimes', 'nullable', 'date'],
            'duration_minutes' => ['sometimes', 'nullable', 'integer', 'min:5', 'max:600'],
            'language' => ['sometimes', Rule::in(array_keys(QuestionPaper::LANGUAGES))],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'settings' => ['sometimes', 'array'],
            ...self::layoutRules('settings.'),
        ]);

        $fields = collect($data)->except('settings')->all();
        if (array_key_exists('instructions', $fields)) {
            $fields['instructions'] = RichText::clean($fields['instructions']);
        }
        if (isset($data['settings'])) {
            $fields['settings'] = array_replace((array) $paper->settings, self::cleanLayout($data['settings']));
        }

        $paper->update($fields + ['updated_by' => $user->id, 'revision' => $paper->revision + 1]);

        return response()->json(['saved' => true, 'revision' => $paper->revision]);
    }

    public function destroy(Request $request, QuestionPaper $paper): RedirectResponse
    {
        $user = $request->user('school');
        abort_unless($paper->canEdit($user) && ($paper->created_by === $user->id || $user->allows('papers.approve')), 403);
        $paper->delete();
        Activity::log('paper.deleted', "Deleted question paper \"{$paper->title}\"");

        return redirect()->route('school.papers.index')->with('success', 'Paper deleted.');
    }

    /** A new draft from an old paper, e.g. last year's paper for this year's exam. */
    public function copy(Request $request, QuestionPaper $paper): RedirectResponse
    {
        $user = $request->user('school');
        abort_unless($paper->canView($user), 404);
        abort_unless($this->classesFor($user)->contains('id', $paper->class_id), 403, 'This paper is for a class you do not teach.');

        $copy = DB::transaction(function () use ($paper, $user) {
            $copy = $paper->replicate(['status', 'review_note', 'submitted_at', 'approved_by', 'approved_at', 'revision']);
            $copy->fill(['title' => $paper->title.' (copy)', 'status' => 'draft', 'revision' => 1, 'created_by' => $user->id, 'updated_by' => $user->id])->save();
            foreach ($paper->sections()->with('questions')->get() as $section) {
                $newSection = $copy->sections()->create($section->only(['position', 'title', 'kind', 'instructions', 'attempt']));
                foreach ($section->questions as $q) {
                    $newSection->questions()->create($q->only(['position', 'type', 'body', 'options', 'answer', 'marks', 'chapter', 'difficulty', 'question_bank_id']) + ['question_paper_id' => $copy->id]);
                }
            }
            $copy->recalculateTotal();

            return $copy;
        });
        Activity::log('paper.copied', "Copied question paper \"{$paper->title}\"", $copy);

        return redirect()->route('school.papers.edit', $copy)->with('success', 'Copy made. Change what you need, then send it for approval.');
    }

    /** The author sends the paper for approval once every question is complete. */
    public function submit(Request $request, QuestionPaper $paper): RedirectResponse
    {
        $user = $request->user('school');
        abort_unless($paper->canView($user) && in_array($paper->status, ['draft', 'returned'], true), 403);

        $problems = PaperContentController::problems($paper);
        if ($problems !== []) {
            return back()->with('error', 'Finish these first: '.implode(' ', array_slice($problems, 0, 3)).(count($problems) > 3 ? ' and '.(count($problems) - 3).' more.' : ''));
        }

        $paper->update(['status' => 'submitted', 'submitted_at' => now(), 'review_note' => null]);
        Activity::log('paper.submitted', "Sent question paper \"{$paper->title}\" for approval", $paper);

        return back()->with('success', 'Sent for approval. You can still read it; changes wait until it is approved or sent back.');
    }

    public function approve(Request $request, QuestionPaper $paper, QuestionMarking $marking): RedirectResponse
    {
        abort_if($paper->status === 'approved', 403, 'This paper is already approved.');
        if (($problems = PaperContentController::problems($paper)) !== []) {
            return back()->with('error', 'This paper is not complete: '.$problems[0]);
        }

        try {
            $note = DB::transaction(function () use ($paper, $request, $marking) {
                $paper->update(['status' => 'approved', 'approved_by' => $request->user('school')->id, 'approved_at' => now(), 'review_note' => null]);

                return $marking->link($paper->fresh());
            });
        } catch (ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }
        Activity::log('paper.approved', "Approved question paper \"{$paper->title}\"", $paper);

        return back()->with('success', 'Approved. The paper is locked and ready to print.'.($note ? ' '.$note : ''));
    }

    public function sendBack(Request $request, QuestionPaper $paper): RedirectResponse
    {
        abort_unless(in_array($paper->status, ['submitted', 'draft'], true), 403);
        $data = $request->validate(['review_note' => ['required', 'string', 'max:2000']], ['review_note.required' => 'Write what the teacher should change.']);

        $paper->update(['status' => 'returned', 'review_note' => $data['review_note']]);
        Activity::log('paper.returned', "Sent back question paper \"{$paper->title}\": {$data['review_note']}", $paper);

        return back()->with('success', 'Sent back to the teacher with your note.');
    }

    /** Unlock an approved paper to change it (it has to be approved again). */
    public function reopen(QuestionPaper $paper, QuestionMarking $marking): RedirectResponse
    {
        abort_unless($paper->status === 'approved', 403);
        if ($marking->hasQuestionMarks($paper)) {
            return back()->with('error', 'Marks were entered question by question from this paper, so it can no longer be changed. Make a copy for a new paper.');
        }
        $paper->update(['status' => 'draft', 'approved_by' => null, 'approved_at' => null]);
        Activity::log('paper.reopened', "Reopened approved question paper \"{$paper->title}\" for changes", $paper);

        return back()->with('success', 'Reopened. Approve it again after the changes.');
    }

    public function print(Request $request, QuestionPaper $paper, PaperPrinter $printer): View
    {
        abort_unless($paper->canView($request->user('school')), 404);
        $set = $this->set($request, $paper);
        Activity::log('paper.printed', "Opened question paper \"{$paper->title}\" for printing (set {$set})", $paper);

        return view('school.papers.print', ['paper' => $paper, 'set' => $set, 'school' => current_school()] + $printer->build($paper, $set));
    }

    public function key(Request $request, QuestionPaper $paper, PaperPrinter $printer): View
    {
        abort_unless($paper->canView($request->user('school')), 404);
        $sets = range(0, max(0, (int) $paper->layout()['sets'] - 1));
        Activity::log('paper.key', "Opened the answer key of \"{$paper->title}\"", $paper);

        return view('school.papers.key', [
            'paper' => $paper,
            'school' => current_school(),
            'sets' => collect($sets)->mapWithKeys(fn ($i) => [chr(65 + $i) => $printer->build($paper, chr(65 + $i))]),
        ]);
    }

    /** The school's default layout for printed papers. */
    public function design(): View
    {
        return view('school.papers.design', ['layout' => array_replace(QuestionPaper::DEFAULT_SETTINGS, (array) current_school()->setting('papers.style', []))]);
    }

    public function saveDesign(Request $request): RedirectResponse
    {
        $data = $request->validate(self::layoutRules(''));
        current_school()->putSettings(['papers.style' => self::cleanLayout($data + ['fields' => $request->input('fields', [])])]);
        Activity::log('paper.design', 'Changed the default design of question papers');

        return back()->with('success', 'Paper design saved. New and existing papers use it unless a paper changes it.');
    }

    /** @return array<string, mixed> */
    public static function layoutRules(string $prefix): array
    {
        return [
            $prefix.'header' => ['sometimes', Rule::in(['classic', 'boxed', 'compact'])],
            $prefix.'show_logo' => ['sometimes', 'boolean'],
            $prefix.'fields' => ['sometimes', 'array'],
            $prefix.'fields.*' => [Rule::in(array_keys(QuestionPaper::HEADER_FIELDS))],
            $prefix.'font_size' => ['sometimes', 'integer', Rule::in([12, 13, 14, 15])],
            $prefix.'mcq_columns' => ['sometimes', 'integer', Rule::in([1, 2, 4])],
            $prefix.'show_marks' => ['sometimes', 'boolean'],
            $prefix.'sets' => ['sometimes', 'integer', 'min:1', 'max:3'],
            $prefix.'objective_separate' => ['sometimes', 'boolean'],
            $prefix.'footer' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    protected static function cleanLayout(array $layout): array
    {
        $clean = array_intersect_key($layout, QuestionPaper::DEFAULT_SETTINGS);
        foreach (['show_logo', 'show_marks', 'objective_separate'] as $flag) {
            if (array_key_exists($flag, $clean)) {
                $clean[$flag] = filter_var($clean[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }
        foreach (['font_size', 'mcq_columns', 'sets'] as $number) {
            if (array_key_exists($number, $clean)) {
                $clean[$number] = (int) $clean[$number];
            }
        }
        if (array_key_exists('fields', $clean)) {
            $clean['fields'] = array_values(array_intersect(array_keys(QuestionPaper::HEADER_FIELDS), (array) $clean['fields']));
        }

        return $clean;
    }

    /** Classes this person may write papers for: all for approvers and exams admins, their own for teachers. */
    protected function classesFor(User $user)
    {
        $sections = $user->teachingSectionIds();

        return SchoolClass::query()->ordered()
            ->when($sections !== null, fn ($q) => $q->whereIn('id', Section::query()->whereIn('id', $sections)->select('class_id')))
            ->get();
    }

    /** The subject must be taught in the class (when the school has linked subjects to classes). */
    protected function ensureSubjectOfClass(int $classId, int $subjectId): void
    {
        $class = SchoolClass::query()->with('subjects:id')->find($classId);
        if ($class && $class->subjects->isNotEmpty() && ! $class->subjects->contains('id', $subjectId)) {
            throw ValidationException::withMessages(['subject_id' => "This subject is not taught in {$class->name}. Add it under Settings, Subjects."]);
        }
    }

    protected function ensureEditable(QuestionPaper $paper, User $user): void
    {
        abort_unless($paper->canView($user), 404);
        abort_unless($paper->canEdit($user), 423, $paper->isLocked() ? 'This paper is approved and locked.' : 'This paper is waiting for approval and cannot be changed now.');
    }

    protected function set(Request $request, QuestionPaper $paper): string
    {
        $sets = (int) $paper->layout()['sets'];
        $set = strtoupper((string) $request->query('set', 'A'));

        return in_array($set, array_map(fn ($i) => chr(65 + $i), range(0, $sets - 1)), true) ? $set : 'A';
    }
}
