<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student takes an optional charge (e.g. transport); amount null means the class amount. */
#[Fillable(['student_id', 'fee_head_id', 'amount'])]
class StudentFeeHead extends Model
{
    use BelongsToSchool;

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'fee_head_id');
    }
}
