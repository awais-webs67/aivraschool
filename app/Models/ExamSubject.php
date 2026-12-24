<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One paper: the subject of a class in an exam, with its maximum and pass marks. */
#[Fillable(['exam_id', 'class_id', 'subject_id', 'question_paper_id', 'max_marks', 'pass_marks', 'paper_date'])]
class ExamSubject extends Model
{
    use BelongsToSchool;

    protected function casts(): array
    {
        return ['max_marks' => 'decimal:2', 'pass_marks' => 'decimal:2', 'paper_date' => 'date'];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /** The approved question paper this exam paper was set from, if any. */
    public function questionPaper(): BelongsTo
    {
        return $this->belongsTo(QuestionPaper::class);
    }

    public function questionMarks(): HasMany
    {
        return $this->hasMany(ExamQuestionMark::class);
    }

    public function marks(): HasMany
    {
        return $this->hasMany(ExamMark::class);
    }
}
