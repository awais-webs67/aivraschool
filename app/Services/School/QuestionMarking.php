<?php

namespace App\Services\School;

use App\Models\ExamSubject;
use App\Models\PaperSection;
use App\Models\QuestionPaper;
use Illuminate\Validation\ValidationException;

/**
 * Joins question papers to marks.
 *
 * - link(): when a paper for an exam is approved, the exam gets that class's subject paper, out of
 *   the question paper's total marks, so the teacher doesn't type the marks scheme twice.
 * - Question by question marking: sections made only of multiple-choice questions are marked from
 *   the letters a student chose, read against the key of the set (A, B, C) they sat, because sets
 *   print those questions and options in another order. Other questions take marks directly.
 * - total(): what the student scored, with "attempt any N" counting only the N best answers.
 */
class QuestionMarking
{
    public function __construct(protected PaperPrinter $printer) {}

    /**
     * Sets up (or updates) the exam paper for an approved question paper.
     *
     * @return string|null a note for the approver, e.g. that the maximum marks were kept
     *
     * @throws ValidationException when another paper's question marks already use this exam paper
     */
    public function link(QuestionPaper $paper): ?string
    {
        if (! $paper->exam_id) {
            return null;
        }
        $paper->loadMissing('exam', 'schoolClass', 'subject');
        $examPaper = ExamSubject::query()->firstOrNew(['exam_id' => $paper->exam_id, 'class_id' => $paper->class_id, 'subject_id' => $paper->subject_id]);

        if ($examPaper->exists && $examPaper->question_paper_id && $examPaper->question_paper_id !== $paper->id && $examPaper->questionMarks()->exists()) {
            throw ValidationException::withMessages(['paper' => "Marks of {$paper->exam->name} {$paper->subject?->name} were already entered question by question from another paper. Approve this paper for another exam, or leave it unlinked."]);
        }

        // A paper linked before and moved to another exam: free the old exam paper.
        ExamSubject::query()->where('question_paper_id', $paper->id)->whereKeyNot($examPaper->id ?? 0)->whereDoesntHave('questionMarks')->update(['question_paper_id' => null]);

        $total = round((float) $paper->total_marks, 2);
        $note = null;
        $examPaper->question_paper_id = $paper->id;
        if ($paper->paper_date) {
            $examPaper->paper_date = $paper->paper_date;
        }

        $higher = $examPaper->exists ? $examPaper->marks()->where('marks', '>', $total)->count() : 0;
        if ($higher > 0) {
            $note = "{$higher} students already have more than {$total} marks in {$paper->subject?->name}, so the paper stays out of ".(float) $examPaper->max_marks.'. Check those marks.';
        } elseif ($paper->exam->is_locked && $examPaper->exists && (float) $examPaper->max_marks !== $total) {
            $note = "{$paper->exam->name} is locked, so its maximum marks were not changed.";
        } elseif (! $examPaper->exists || (float) $examPaper->max_marks !== $total) {
            $pass = $examPaper->exists && (float) $examPaper->max_marks > 0
                ? (float) $examPaper->pass_marks / (float) $examPaper->max_marks
                : (float) current_school()->setting('exams.pass_percent', 33) / 100;
            $examPaper->max_marks = $total;
            $examPaper->pass_marks = round($total * $pass * 2) / 2; // to the nearest half mark
        }
        $examPaper->save();

        return $note ?? "Linked to {$paper->exam->name}: {$paper->schoolClass?->name} {$paper->subject?->name}, out of ".(float) $examPaper->max_marks.'.';
    }

    /** Exam papers whose marks were entered question by question from this paper. */
    public function hasQuestionMarks(QuestionPaper $paper): bool
    {
        return ExamSubject::query()->where('question_paper_id', $paper->id)->whereHas('questionMarks')->exists();
    }

    /**
     * The paper's sections as the marks sheet shows them.
     *
     * @return list<array{section: PaperSection, letters: bool, questions: list<array{id: int, number: int, marks: float, type: string, options: int}>}>
     */
    public function sheet(QuestionPaper $paper): array
    {
        $paper->loadMissing('sections.questions');
        $number = 0;
        $sheet = [];
        foreach ($paper->sections as $s) {
            $questions = [];
            foreach ($s->questions as $q) {
                $questions[] = [
                    'id' => $q->id, 'number' => ++$number, 'marks' => (float) $q->marks, 'type' => $q->type,
                    'options' => count(array_filter($q->options ?? [], fn ($o) => trim(strip_tags($o['html'] ?? '', '<img>')) !== '' || ! empty($o['correct']))),
                ];
            }
            $sheet[] = ['section' => $s, 'letters' => $questions !== [] && $s->questions->every(fn ($q) => $q->type === 'mcq'), 'questions' => $questions];
        }

        return $sheet;
    }

    /**
     * For each set: section id => the questions in printed order, each with the original option index
     * behind each printed letter and which one is right. Used to read a student's letters.
     *
     * @return array<string, array<int, list<array{id: int, marks: float, map: list<int>, right: ?int}>>>
     */
    public function keys(QuestionPaper $paper): array
    {
        $sets = max(1, (int) $paper->layout()['sets']);
        $keys = [];
        foreach (range(0, $sets - 1) as $i) {
            $set = chr(65 + $i);
            foreach ($this->printer->build($paper, $set)['sections'] as $part) {
                $keys[$set][$part['section']->id] = collect($part['questions'])->filter(fn ($r) => $r['q']->type === 'mcq')->map(fn ($r) => [
                    'id' => $r['q']->id,
                    'marks' => (float) $r['q']->marks,
                    'map' => array_column($r['options'], 'index'),
                    'right' => collect($r['options'])->firstWhere('correct', true)['index'] ?? null,
                ])->values()->all();
            }
        }

        return $keys;
    }

    /**
     * Reads the letters a student chose ("bcad", "b c a -", "2 3 1 4"): one per question in the order
     * printed on their set. "-" or "0" means not answered.
     *
     * @return list<?int> printed position chosen for each question (null: not answered)
     *
     * @throws \InvalidArgumentException with a message for the teacher
     */
    public function parseLetters(string $text, int $questions): array
    {
        $text = mb_strtolower(trim($text));
        $tokens = preg_match('/\d{2}|\s|,/', $text) ? preg_split('/[\s,]+/', $text, -1, PREG_SPLIT_NO_EMPTY) : mb_str_split(str_replace([' ', ','], '', $text));
        if (count($tokens) > $questions) {
            throw new \InvalidArgumentException('has '.count($tokens)." answers but the section has {$questions} questions");
        }

        return array_map(function ($t) {
            return match (true) {
                in_array($t, ['-', '0', '.', '_', 'x'], true) => null,
                (bool) preg_match('/^[a-h]$/', $t) => ord($t) - 97,
                (bool) preg_match('/^[1-8]$/', $t) => (int) $t - 1,
                default => throw new \InvalidArgumentException("\"{$t}\" is not an option letter (use a, b, c, d, or - for no answer)"),
            };
        }, array_values($tokens));
    }

    /**
     * Total of one student's question marks (question id => marks), with "attempt any N".
     *
     * @param  array<int, float|null>  $marks
     */
    public function total(QuestionPaper $paper, array $marks): float
    {
        $paper->loadMissing('sections.questions');
        $total = 0.0;
        foreach ($paper->sections as $section) {
            $got = $section->questions->map(fn ($q) => $marks[$q->id] ?? null)->filter(fn ($m) => $m !== null)->map(fn ($m) => (float) $m)->sortDesc()->values();
            $total += (float) ($section->attempt ? $got->take($section->attempt)->sum() : $got->sum());
        }

        return round($total, 2);
    }
}
