<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A part of a paper, e.g. "Section A: Objective", with its own instructions and "attempt any N". */
class PaperSection extends Model
{
    use BelongsToSchool;

    protected $guarded = ['id', 'school_id'];

    /** Ready-made sections: kind => [title, instructions, question type, marks each]. */
    public const KINDS = [
        'objective' => ['Objective', 'Choose the correct answer.', 'mcq', 1],
        'short' => ['Short questions', 'Write short answers.', 'short', 2],
        'long' => ['Long questions', 'Answer in detail.', 'long', 5],
        'custom' => ['Questions', null, 'short', 1],
    ];

    /** Urdu titles and instructions for the same ready-made sections. */
    public const KINDS_UR = [
        'objective' => ['معروضی حصہ', 'درست جواب کا انتخاب کریں۔'],
        'short' => ['مختصر سوالات', 'مختصر جوابات لکھیں۔'],
        'long' => ['تفصیلی سوالات', 'تفصیل سے جواب دیں۔'],
        'custom' => ['سوالات', null],
    ];

    public const LETTERS_UR = ['الف', 'ب', 'ج', 'د', 'ہ', 'و', 'ز', 'ح', 'ط', 'ی'];

    /**
     * Title and instructions for a new section, e.g. "Section B: Short questions" or "حصہ ب: مختصر سوالات".
     *
     * @return array{title: string, instructions: ?string}
     */
    public static function starter(string $kind, int $index, bool $urdu): array
    {
        if ($urdu) {
            [$name, $instructions] = self::KINDS_UR[$kind];

            return ['title' => 'حصہ '.(self::LETTERS_UR[$index] ?? $index + 1).': '.$name, 'instructions' => $instructions];
        }
        [$name, $instructions] = self::KINDS[$kind];

        return ['title' => 'Section '.chr(65 + min($index, 25)).': '.$name, 'instructions' => $instructions];
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(QuestionPaper::class, 'question_paper_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(PaperQuestion::class)->orderBy('position')->orderBy('id');
    }

    public function maxMarks(): float
    {
        $marks = $this->questions->pluck('marks')->map(fn ($m) => (float) $m)->sortDesc()->values();

        return (float) ($this->attempt ? $marks->take($this->attempt)->sum() : $marks->sum());
    }
}
