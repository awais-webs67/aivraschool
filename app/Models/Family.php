<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A family: brothers and sisters at the school. They share a family number, parents' details,
 * one fee account (family voucher and payment), sibling discount and parent login.
 *
 * Every student belongs to a family. A new student joins the family with the same parent phone,
 * or starts a new one (see Student::booted).
 */
class Family extends Model
{
    use BelongsToSchool;

    protected $guarded = ['id', 'school_id'];

    /** Details the family shares with each child's record (kept the same on both). */
    public const PARENT_FIELDS = [
        'father_name', 'father_phone', 'father_national_id', 'father_occupation', 'mother_name', 'mother_phone',
        'guardian_name', 'guardian_relation', 'guardian_phone', 'email', 'address', 'city',
    ];

    protected static function booted(): void
    {
        static::creating(function (Family $family) {
            $family->code = filled($family->code) ? strtoupper(trim($family->code)) : self::nextCode();
        });

        static::saving(function (Family $family) {
            $family->phone_key = User::normalizePhone($family->mainPhone());
        });
    }

    /** Next free family number: F-0001, F-0002 … */
    public static function nextCode(): string
    {
        $n = (int) static::query()->where('code', 'like', 'F-%')->max(DB::raw('CAST(SUBSTR(code, 3) AS UNSIGNED)')) + 1;

        do {
            $code = 'F-'.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }

    /** The family whose main phone matches, or null. */
    public static function findByPhone(?string $phone): ?self
    {
        $key = User::normalizePhone($phone);

        return $key ? static::query()->where('phone_key', $key)->oldest('id')->first() : null;
    }

    /** A new family with the parent details of a student. */
    public static function startFor(Student $student, ?string $code = null): self
    {
        return static::create(['code' => $code] + $student->only(self::PARENT_FIELDS));
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function activeStudents(): HasMany
    {
        return $this->students()->where('status', 'active');
    }

    /** Studying children, eldest first (highest class, then date of birth): the order used for sibling discounts. */
    public function childrenByAge(): HasMany
    {
        return $this->activeStudents()->with('schoolClass', 'section')
            ->orderByDesc(SchoolClass::select('sort_order')->whereColumn('classes.id', 'students.class_id'))
            ->orderByRaw('date_of_birth is null, date_of_birth')
            ->orderBy('id');
    }

    /** Families with at least this many studying children. */
    public function scopeWithChildren(Builder $query, int $atLeast = 1): void
    {
        $query->has('activeStudents', '>=', $atLeast);
    }

    public function mainPhone(): ?string
    {
        return $this->father_phone ?: $this->guardian_phone ?: $this->mother_phone;
    }

    /** "Raza Ahmed", or the guardian / mother when there is no father. */
    public function headName(): string
    {
        return $this->father_name ?: $this->guardian_name ?: $this->mother_name ?: 'Family '.$this->code;
    }

    /** Copies the family's parent details onto every child, so their records stay the same. */
    public function syncChildren(): void
    {
        $this->students()->update($this->only(self::PARENT_FIELDS));
    }

    /**
     * Parent logins linked to any child of the family can see every studying child of it.
     */
    public function syncParentLogins(): void
    {
        $ids = $this->students()->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }

        $active = $this->activeStudents()->pluck('id')->all();
        User::query()->where('role', 'parent')->whereHas('children', fn ($q) => $q->whereIn('students.id', $ids))->get()
            ->each(fn (User $parent) => $parent->children()->syncWithoutDetaching($active));
    }

    /** Other families that look like the same one (same phone or father's CNIC). */
    public function lookalikes()
    {
        $cnic = preg_replace('/\D/', '', (string) $this->father_national_id);

        if (! $this->phone_key && strlen($cnic) < 5) {
            return collect();
        }

        return static::query()->whereKeyNot($this->id)
            ->where(fn ($q) => $q
                ->when($this->phone_key, fn ($q, $key) => $q->orWhere('phone_key', $key))
                ->when(strlen($cnic) >= 5, fn ($q) => $q->orWhere('father_national_id', $this->father_national_id)))
            ->withCount('activeStudents')->limit(5)->get();
    }

    /**
     * Moves every child of another family into this one and removes the other family.
     */
    public function absorb(self $other): int
    {
        return DB::transaction(function () use ($other) {
            $moved = $other->students()->update(['family_id' => $this->id] + $this->only(self::PARENT_FIELDS));
            $other->delete();
            $this->syncParentLogins();

            return $moved;
        });
    }
}
