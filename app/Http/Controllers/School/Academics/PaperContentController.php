<?php

namespace App\Http\Controllers\School\Academics;

use App\Http\Controllers\Controller;
use App\Models\BankQuestion;
use App\Models\PaperImage;
use App\Models\PaperQuestion;
use App\Models\PaperSection;
use App\Models\QuestionPaper;
use App\Support\RichText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * The paper builder's saves (JSON): sections, questions with their answers, pictures, and the
 * question bank. Every change checks that the paper may be changed by this person and keeps the
 * paper's total marks and revision up to date.
 */
class PaperContentController extends Controller
{
    public function addSection(Request $request, QuestionPaper $paper): JsonResponse
    {
        $this->editable($request, $paper);
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(PaperSection::KINDS))]]);
        $n = $paper->sections()->count();

        $paper->sections()->create(['position' => $n, 'kind' => $data['kind']] + PaperSection::starter($data['kind'], $n, $paper->isUrdu()));

        return $this->saved($request, $paper);
    }

    public function updateSection(Request $request, QuestionPaper $paper, PaperSection $section): JsonResponse
    {
        $this->editable($request, $paper, $section);
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:500'],
            'attempt' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $section->update($data);

        return $this->saved($request, $paper);
    }

    public function deleteSection(Request $request, QuestionPaper $paper, PaperSection $section): JsonResponse
    {
        $this->editable($request, $paper, $section);
        $section->delete();
        $this->renumber($paper->sections()->get());
        $this->relabel($paper);

        return $this->saved($request, $paper);
    }

    public function moveSection(Request $request, QuestionPaper $paper, PaperSection $section): JsonResponse
    {
        $this->editable($request, $paper, $section);
        $this->move($paper->sections()->get(), $section, $request->input('direction') === 'up' ? -1 : 1);
        $this->relabel($paper);

        return $this->saved($request, $paper);
    }

    public function addQuestion(Request $request, QuestionPaper $paper, PaperSection $section): JsonResponse
    {
        $this->editable($request, $paper, $section);
        $data = $request->validate(['type' => ['nullable', Rule::in(array_keys(PaperQuestion::TYPES))]]);
        $type = $data['type'] ?? PaperSection::KINDS[$section->kind][2] ?? 'short';
        $last = $section->questions()->latest('position')->first();

        $question = $section->questions()->create([
            'question_paper_id' => $paper->id,
            'position' => ($last?->position ?? -1) + 1,
            'type' => $type,
            'options' => self::blankOptions($type),
            // Questions in a section usually carry the same marks: start from the last one's.
            'marks' => $last?->marks ?? PaperSection::KINDS[$section->kind][3] ?? 1,
            'chapter' => $last?->chapter,
        ]);

        return $this->saved($request, $paper, ['added' => $question->id]);
    }

    public function updateQuestion(Request $request, QuestionPaper $paper, PaperQuestion $question): JsonResponse
    {
        $this->editable($request, $paper, $question);
        $data = $request->validate([
            'type' => ['sometimes', Rule::in(array_keys(PaperQuestion::TYPES))],
            'body' => ['sometimes', 'nullable', 'string', 'max:100000'],
            'options' => ['sometimes', 'nullable', 'array', 'max:12'],
            'options.*.html' => ['nullable', 'string', 'max:20000'],
            'options.*.correct' => ['nullable', 'boolean'],
            'options.*.left' => ['nullable', 'string', 'max:500'],
            'options.*.right' => ['nullable', 'string', 'max:500'],
            'answer' => ['sometimes', 'nullable', 'string', 'max:50000'],
            'marks' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'chapter' => ['sometimes', 'nullable', 'string', 'max:100'],
            'difficulty' => ['sometimes', 'nullable', Rule::in(array_keys(PaperQuestion::DIFFICULTIES))],
        ]);

        $type = $data['type'] ?? $question->type;
        $fields = collect($data)->only(['type', 'marks', 'chapter', 'difficulty'])->all();
        if (array_key_exists('body', $data)) {
            $fields['body'] = RichText::clean($data['body']);
        }
        if (array_key_exists('answer', $data)) {
            $fields['answer'] = $type === 'true_false' ? (in_array($data['answer'], ['true', 'false'], true) ? $data['answer'] : null) : RichText::clean($data['answer']);
        }
        if (array_key_exists('options', $data) || isset($data['type'])) {
            $fields['options'] = self::cleanOptions($type, $data['options'] ?? ($type === $question->type ? $question->options : null));
        }

        $question->update($fields);

        return $this->saved($request, $paper);
    }

    public function deleteQuestion(Request $request, QuestionPaper $paper, PaperQuestion $question): JsonResponse
    {
        $this->editable($request, $paper, $question);
        $section = $question->section;
        $question->delete();
        $this->renumber($section->questions()->get());

        return $this->saved($request, $paper);
    }

    public function moveQuestion(Request $request, QuestionPaper $paper, PaperQuestion $question): JsonResponse
    {
        $this->editable($request, $paper, $question);
        $this->move($question->section->questions()->get(), $question, $request->input('direction') === 'up' ? -1 : 1);

        return $this->saved($request, $paper);
    }

    public function copyQuestion(Request $request, QuestionPaper $paper, PaperQuestion $question): JsonResponse
    {
        $this->editable($request, $paper, $question);
        $section = $question->section;
        $section->questions()->where('position', '>', $question->position)->increment('position');
        $copy = $question->replicate(['question_bank_id']);
        $copy->position = $question->position + 1;
        $copy->save();

        return $this->saved($request, $paper, ['added' => $copy->id]);
    }

    /** Keep a question for later papers (the copy in the bank is separate from the paper). */
    public function saveToBank(Request $request, QuestionPaper $paper, PaperQuestion $question): JsonResponse
    {
        $user = $request->user('school');
        abort_unless($paper->canView($user), 404);
        abort_unless($question->question_paper_id === $paper->id, 404);
        if ($question->problem()) {
            return response()->json(['message' => 'Finish the question first: '.$question->problem()], 422);
        }

        $bank = BankQuestion::create($question->only(['type', 'body', 'options', 'answer', 'marks', 'chapter', 'difficulty']) + [
            'class_id' => $paper->class_id, 'subject_id' => $paper->subject_id, 'created_by' => $user->id,
        ]);
        $question->update(['question_bank_id' => $bank->id]);

        return response()->json(['message' => 'Saved to the question bank.', 'bank_id' => $bank->id]);
    }

    /** Questions from the bank for this paper's subject (and class), newest first. */
    public function searchBank(Request $request, QuestionPaper $paper): JsonResponse
    {
        abort_unless($paper->canView($request->user('school')), 404);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(array_keys(PaperQuestion::TYPES))],
            'chapter' => ['nullable', 'string', 'max:100'],
            'all_classes' => ['nullable', 'boolean'],
        ]);

        $used = $paper->questions()->whereNotNull('question_bank_id')->pluck('question_bank_id')->flip();
        $rows = BankQuestion::query()->where('subject_id', $paper->subject_id)
            ->when(! ($filters['all_classes'] ?? false), fn ($q) => $q->where(fn ($q) => $q->where('class_id', $paper->class_id)->orWhereNull('class_id')))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($filters['chapter'] ?? null, fn ($q, $c) => $q->where('chapter', $c))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where('body', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $t).'%'))
            ->with('schoolClass')->latest('id')->limit(50)->get();

        return response()->json(['questions' => $rows->map(fn (BankQuestion $b) => [
            'id' => $b->id, 'type' => $b->type, 'type_label' => PaperQuestion::TYPES[$b->type] ?? $b->type,
            'text' => RichText::text($b->body, 220), 'marks' => (float) $b->marks, 'chapter' => $b->chapter,
            'class' => $b->schoolClass?->name, 'used' => $b->times_used, 'in_paper' => isset($used[$b->id]),
        ])]);
    }

    public function addFromBank(Request $request, QuestionPaper $paper, PaperSection $section): JsonResponse
    {
        $this->editable($request, $paper, $section);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:50'], 'ids.*' => ['integer']]);
        $bank = BankQuestion::query()->where('subject_id', $paper->subject_id)->whereIn('id', $data['ids'])->get();
        $position = (int) $section->questions()->max('position') + 1;

        DB::transaction(function () use ($bank, $section, $paper, &$position) {
            foreach ($bank as $b) {
                $section->questions()->create($b->only(['type', 'body', 'options', 'answer', 'marks', 'chapter', 'difficulty']) + [
                    'question_paper_id' => $paper->id, 'position' => $position++, 'question_bank_id' => $b->id,
                ]);
                $b->increment('times_used', 1, ['last_used_at' => now()]);
            }
        });

        return $this->saved($request, $paper, ['message' => $bank->count().' '.Str::plural('question', $bank->count()).' added from the bank.']);
    }

    /** A picture or diagram for a question: JPG, PNG or WebP up to 4 MB, kept privately. */
    public function uploadImage(Request $request, QuestionPaper $paper): JsonResponse
    {
        $this->editable($request, $paper);
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096']], ['image.max' => 'Use a picture smaller than 4 MB.']);
        $file = $request->file('image');

        $image = PaperImage::create([
            'question_paper_id' => $paper->id,
            'path' => $file->storeAs('schools/'.$paper->school_id.'/papers', Str::random(32).'.'.$file->extension()),
            'size' => $file->getSize(),
            'uploaded_by' => $request->user('school')->id,
        ]);

        return response()->json(['url' => self::imageUrl($image)]);
    }

    public function image(Request $request, PaperImage $paperImage): Response
    {
        $paper = $paperImage->question_paper_id ? QuestionPaper::find($paperImage->question_paper_id) : null;
        $user = $request->user('school');
        abort_unless($paper?->canView($user) || $paperImage->uploaded_by === $user->id || $user->allows('papers.approve'), 404);
        abort_unless(Storage::exists($paperImage->path), 404);

        return Storage::response($paperImage->path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    /** Path (without the host, so it works under any address) the editor puts in <img src>. */
    public static function imageUrl(PaperImage $image): string
    {
        return parse_url(route('school.papers.image', $image), PHP_URL_PATH);
    }

    /**
     * Everything the builder needs, for the page and after each save.
     *
     * @return array<string, mixed>
     */
    public static function state(QuestionPaper $paper): array
    {
        $paper->loadMissing('sections.questions');
        $number = 0;

        return [
            'status' => $paper->status,
            'revision' => $paper->revision,
            'total' => (float) $paper->total_marks,
            'sections' => $paper->sections->values()->map(fn (PaperSection $s) => [
                'id' => $s->id, 'title' => $s->title, 'kind' => $s->kind, 'instructions' => $s->instructions, 'attempt' => $s->attempt,
                'marks' => $s->maxMarks(),
                'questions' => $s->questions->values()->map(function (PaperQuestion $q) use (&$number) {
                    return [
                        'id' => $q->id, 'number' => ++$number, 'type' => $q->type, 'body' => (string) $q->body,
                        'options' => $q->options ?? [], 'answer' => (string) $q->answer, 'marks' => (float) $q->marks,
                        'chapter' => $q->chapter, 'difficulty' => $q->difficulty, 'in_bank' => (bool) $q->question_bank_id, 'problem' => $q->problem(),
                    ];
                })->all(),
            ])->all(),
            'problems' => self::problems($paper),
        ];
    }

    /** @return list<string> e.g. "Q3: Mark the right option." */
    public static function problems(QuestionPaper $paper): array
    {
        $paper->loadMissing('sections.questions');
        $problems = [];
        $number = 0;
        foreach ($paper->sections as $section) {
            if ($section->questions->isEmpty()) {
                $problems[] = "{$section->title} has no questions.";
            }
            if ($section->attempt && $section->attempt > $section->questions->count()) {
                $problems[] = "{$section->title}: attempt {$section->attempt} but only {$section->questions->count()} questions.";
            }
            foreach ($section->questions as $q) {
                $number++;
                if ($p = $q->problem()) {
                    $problems[] = "Q{$number}: {$p}";
                }
            }
        }
        if ($paper->sections->isEmpty()) {
            $problems[] = 'Add a section and some questions.';
        }

        return $problems;
    }

    protected static function blankOptions(string $type): ?array
    {
        return match ($type) {
            'mcq' => array_fill(0, 4, ['html' => '', 'correct' => false]),
            'matching' => array_fill(0, 4, ['left' => '', 'right' => '']),
            default => null,
        };
    }

    protected static function cleanOptions(string $type, ?array $options): ?array
    {
        if ($type === 'mcq') {
            $options = array_values($options ?: self::blankOptions('mcq'));
            $correctSeen = false;

            return array_map(function ($o) use (&$correctSeen) {
                $correct = ! $correctSeen && filter_var($o['correct'] ?? false, FILTER_VALIDATE_BOOLEAN); // one right answer
                $correctSeen = $correctSeen || $correct;

                return ['html' => RichText::clean($o['html'] ?? ''), 'correct' => $correct];
            }, $options);
        }
        if ($type === 'matching') {
            return array_map(fn ($o) => ['left' => trim(strip_tags((string) ($o['left'] ?? ''))), 'right' => trim(strip_tags((string) ($o['right'] ?? '')))], array_values($options ?: self::blankOptions('matching')));
        }

        return null;
    }

    /** Checks the paper (and the section or question) may be changed by this person. */
    protected function editable(Request $request, QuestionPaper $paper, PaperSection|PaperQuestion|null $item = null): void
    {
        $user = $request->user('school');
        abort_unless($paper->canView($user), 404);
        abort_unless($item === null || $item->question_paper_id === $paper->id, 404);
        abort_unless($paper->canEdit($user), 423, $paper->isLocked() ? 'This paper is approved and locked. Reopen it to make changes.' : 'This paper is waiting for approval and cannot be changed now.');
    }

    protected function saved(Request $request, QuestionPaper $paper, array $extra = []): JsonResponse
    {
        $paper->recalculateTotal();
        $paper->forceFill(['revision' => $paper->revision + 1, 'updated_by' => $request->user('school')->id])->save();
        $paper->unsetRelation('sections');

        return response()->json(['state' => self::state($paper->fresh())] + $extra);
    }

    /** Sections still named "Section B: …" / "حصہ ب: …" follow their new place; titles the teacher wrote stay. */
    protected function relabel(QuestionPaper $paper): void
    {
        foreach ($paper->sections()->get()->values() as $i => $section) {
            $letter = $paper->isUrdu() ? (PaperSection::LETTERS_UR[$i] ?? null) : ($i < 26 ? chr(65 + $i) : null);
            $pattern = $paper->isUrdu() ? '/^حصہ ('.implode('|', PaperSection::LETTERS_UR).'): /u' : '/^Section [A-Z]: /';
            if ($letter && preg_match($pattern, $section->title)) {
                $title = preg_replace($pattern, ($paper->isUrdu() ? 'حصہ ' : 'Section ').$letter.': ', $section->title, 1);
                $title === $section->title ?: $section->forceFill(['title' => $title])->save();
            }
        }
    }

    protected function renumber($items): void
    {
        $items->values()->each(fn ($item, $i) => $item->position === $i ?: $item->forceFill(['position' => $i])->save());
    }

    protected function move($items, $item, int $step): void
    {
        $list = $items->values();
        $from = $list->search(fn ($i) => $i->id === $item->id);
        $to = $from + $step;
        if ($from === false || $to < 0 || $to >= $list->count()) {
            return;
        }
        $moved = $list->all();
        [$moved[$from], $moved[$to]] = [$moved[$to], $moved[$from]];
        $this->renumber(collect($moved));
    }
}
