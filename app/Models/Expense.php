<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money the school spent (salaries are not here; they come with payroll later). */
class Expense extends Model
{
    use BelongsToSchool;

    protected $guarded = ['id', 'school_id'];

    /** Suggested categories; schools may type their own. */
    public const CATEGORIES = ['Utilities', 'Rent', 'Repairs & maintenance', 'Stationery', 'Cleaning', 'Transport & fuel', 'Events', 'Furniture & equipment', 'Printing', 'Internet & phone', 'Refreshments', 'Other'];

    public const METHODS = ['cash' => 'Cash', 'bank' => 'Bank transfer', 'cheque' => 'Cheque', 'online' => 'Online / mobile wallet', 'card' => 'Card'];

    protected function casts(): array
    {
        return ['spent_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
