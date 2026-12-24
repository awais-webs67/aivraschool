<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A picture or diagram used in a question (stored privately, served only to people allowed to see papers). */
class PaperImage extends Model
{
    use BelongsToSchool;

    protected $guarded = ['id', 'school_id'];
}
