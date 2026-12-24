<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'code', 'type'])]
class Subject extends Model
{
    use BelongsToSchool;

    public const TYPES = [
        'theory' => 'Theory',
        'practical' => 'Practical',
        'both' => 'Theory + Practical',
    ];

    /** Common subjects, offered as a one-click start. */
    public const STANDARD = [
        'English', 'Urdu', 'Mathematics', 'General Science', 'Islamiyat', 'Social Studies',
        'Computer Science', 'General Knowledge', 'Physics', 'Chemistry', 'Biology',
        'Pakistan Studies', 'Art & Drawing',
    ];

    /** The usual subjects of a class in Pakistan, by its level, read from the class name ("Class 7", "Nursery"). */
    public static function standardFor(string $className): array
    {
        $n = preg_match('/\b(\d{1,2})\b/', $className, $m) ? (int) $m[1] : 0;

        return match (true) {
            $n === 0 => ['English', 'Urdu', 'Mathematics', 'General Knowledge', 'Art & Drawing'],
            $n <= 3 => ['English', 'Urdu', 'Mathematics', 'General Knowledge', 'Islamiyat', 'Computer Science', 'Art & Drawing'],
            $n <= 5 => ['English', 'Urdu', 'Mathematics', 'General Science', 'Social Studies', 'Islamiyat', 'Computer Science', 'Art & Drawing'],
            $n <= 8 => ['English', 'Urdu', 'Mathematics', 'General Science', 'Social Studies', 'Islamiyat', 'Computer Science'],
            default => ['English', 'Urdu', 'Mathematics', 'Physics', 'Chemistry', 'Biology', 'Computer Science', 'Islamiyat', 'Pakistan Studies'],
        };
    }

    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(SchoolClass::class, 'class_subject', 'subject_id', 'class_id')->ordered();
    }
}
