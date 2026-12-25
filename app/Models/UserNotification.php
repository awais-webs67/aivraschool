<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** One line under the bell. Made by App\Support\Notify. */
class UserNotification extends Model
{
    use BelongsToSchool;

    protected $guarded = ['id', 'school_id'];

    public const ICONS = [
        'message' => 'messages', 'diary' => 'diary', 'result' => 'exam', 'absent' => 'alert',
        'fee' => 'wallet', 'notice' => 'megaphone', 'leave' => 'calendar',
    ];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
