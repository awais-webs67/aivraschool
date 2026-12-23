<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One diary / homework entry for a section. */
#[Fillable(['section_id', 'subject_id', 'type', 'date', 'due_date', 'title', 'details', 'attachment_path', 'attachment_name', 'created_by'])]
class Homework extends Model
{
    use BelongsToSchool;

    protected $table = 'homework';

    /** Kinds of diary entry. Lesson plans are for staff; parents see homework and class notes. */
    public const TYPES = ['homework' => 'Homework', 'classwork' => 'Class notes', 'lesson_plan' => 'Lesson plan'];

    public function scopeForParents(Builder $query): void
    {
        $query->where('type', '!=', 'lesson_plan');
    }

    protected function casts(): array
    {
        return ['date' => 'date', 'due_date' => 'date'];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
