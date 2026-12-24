<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A question kept in the school's question bank, to reuse in later papers. */
class BankQuestion extends Model
{
    use BelongsToSchool;

    protected $table = 'question_bank';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['options' => 'array', 'marks' => 'decimal:2', 'last_used_at' => 'datetime'];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
