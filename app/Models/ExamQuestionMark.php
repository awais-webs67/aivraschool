<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student's marks on one question of a paper; for MCQs also the option they chose. */
class ExamQuestionMark extends Model
{
    use BelongsToSchool;

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['marks' => 'decimal:2', 'chosen' => 'integer'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(PaperQuestion::class, 'paper_question_id');
    }
}
