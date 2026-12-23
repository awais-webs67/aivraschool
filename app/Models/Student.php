<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * A student of the school. Parents / guardian details are kept on the same row.
 */
class Student extends Model
{
    use BelongsToSchool;

    protected $guarded = ['id', 'school_id'];

    public const STATUSES = ['active' => 'Studying', 'left' => 'Left', 'graduated' => 'Passed out'];

    public const GENDERS = ['male' => 'Male', 'female' => 'Female'];

    public const CATEGORIES = ['Regular', 'Scholarship', 'Staff child', 'Sibling', 'Orphan', 'Special needs'];

    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    /** Columns accepted by the form and the import (in this order on the import template). */
    public const IMPORT_COLUMNS = [
        'admission_no', 'name', 'gender', 'date_of_birth', 'class', 'section', 'roll_no', 'father_name', 'father_phone',
        'father_national_id', 'mother_name', 'mother_phone', 'address', 'city', 'national_id', 'admission_date', 'family_no',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'admission_date' => 'date',
            'left_on' => 'date',
            'fee_discount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Student $student) {
            if (blank($student->admission_no)) {
                $student->admission_no = self::nextAdmissionNo();
            }
        });

        // Every student is in a family: the one with the same parent phone, or a new one.
        static::creating(function (Student $student) {
            $student->family_id ??= (Family::findByPhone($student->parentPhone()) ?? Family::startFor($student))->id;
        });

        // A parent who can already see a brother or sister sees the new child too.
        static::created(fn (Student $student) => $student->family?->syncParentLogins());
    }

    /** Next admission number: the year plus a running number, e.g. 2026-0042. */
    public static function nextAdmissionNo(): string
    {
        $prefix = now()->format('Y').'-';
        $n = static::query()->where('admission_no', 'like', $prefix.'%')->count() + 1;

        do {
            $no = $prefix.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
        } while (static::query()->where('admission_no', $no)->exists());

        return $no;
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active');
    }

    /** Parent logins that can see this student. */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardian_student')->withTimestamps();
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    /** Brothers and sisters: the other students of the same family. */
    public function siblings(): Collection
    {
        return $this->family_id
            ? static::query()->where('family_id', $this->family_id)->whereKeyNot($this->id)->with('schoolClass', 'section')->get()
            : collect();
    }

    public function classLabel(): string
    {
        return trim(($this->schoolClass?->name ?? 'No class').($this->section ? ' – '.$this->section->name : ''));
    }

    public function parentPhone(): ?string
    {
        return $this->father_phone ?: $this->guardian_phone ?: $this->mother_phone;
    }

    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
    }

    public function age(): ?int
    {
        return $this->date_of_birth?->age;
    }
}
