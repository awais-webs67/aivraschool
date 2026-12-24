<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One question on a paper, with its right answer. Body, options and answer are sanitised HTML. */
class PaperQuestion extends Model
{
    use BelongsToSchool;

    protected $guarded = ['id', 'school_id'];

    public const TYPES = [
        'mcq' => 'Multiple choice',
        'true_false' => 'True / false',
        'fill' => 'Fill in the blank',
        'matching' => 'Match the columns',
        'short' => 'Short question',
        'long' => 'Long question',
    ];

    public const DIFFICULTIES = ['easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard'];

    protected function casts(): array
    {
        return ['options' => 'array', 'marks' => 'decimal:2'];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(PaperSection::class, 'paper_section_id');
    }

    /** For MCQs: index of the right option, or null when none is marked yet. */
    public function correctIndex(): ?int
    {
        foreach ($this->options ?? [] as $i => $option) {
            if (! empty($option['correct'])) {
                return $i;
            }
        }

        return null;
    }

    /** What still needs doing before the paper can go for approval, e.g. "no right answer marked". */
    public function problem(): ?string
    {
        $text = trim(strip_tags((string) $this->body, '<img>'));

        return match (true) {
            $text === '' => 'The question is empty.',
            $this->type === 'mcq' && count(array_filter($this->options ?? [], fn ($o) => trim(strip_tags($o['html'] ?? '', '<img>')) !== '')) < 2 => 'Add at least two options.',
            $this->type === 'mcq' && $this->correctIndex() === null => 'Mark the right option.',
            $this->type === 'true_false' && ! in_array($this->answer, ['true', 'false'], true) => 'Choose whether it is true or false.',
            $this->type === 'matching' && count($this->options ?? []) < 2 => 'Add at least two pairs to match.',
            (float) $this->marks <= 0 => 'Give it some marks.',
            default => null,
        };
    }
}
