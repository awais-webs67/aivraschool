<?php

namespace App\Models;

use App\Support\HasTwoFactor;
use App\Support\SchoolAccess;
use App\Support\Tenancy\BelongsToSchool;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A person using one school's portal (admin, principal, staff, teacher...).
 */
#[Fillable(['school_id', 'name', 'email', 'phone', 'password', 'role', 'job_title', 'permissions', 'is_active'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToSchool, HasFactory, HasTwoFactor;

    /** The people who use a school portal (see docs/REBUILD_PLAN.md). */
    public const ROLES = [
        'principal' => 'Principal',
        'admin' => 'School Admin',
        'teacher' => 'Teacher',
        'parent' => 'Parent',
    ];

    public const ROLE_HINTS = [
        'principal' => 'Owns the school account: everything, school settings and who can do what.',
        'admin' => 'Only the modules the principal gives them.',
        'teacher' => 'Their own classes: attendance, diary, marks and parents.',
        'parent' => 'Their own children: attendance, fees, results and homework.',
    ];

    /**
     * Modules the principal can give a school admin: key => [label, what it covers, plan module (null = every plan)].
     */
    /**
     * Ready-made school admin jobs, as in the architecture (Admin 1: admissions, Admin 2: fees…).
     * Picking one ticks its modules; the principal can still change them.
     * key => [job title, what they do, modules]
     */
    public const ADMIN_ROLES = [
        'admissions' => ['Admissions officer', 'Enquiries, new admissions and student records', ['admissions', 'students']],
        'fees' => ['Fee manager', 'Fee vouchers, collection, defaulters and fee reports', ['fees', 'reports']],
        'accounts' => ['Accountant', 'Fees, school expenses and money reports', ['fees', 'expenses', 'reports']],
        'academics' => ['Academic coordinator', 'Attendance, diary, announcements and exams of every class', ['attendance', 'homework', 'announcements', 'exams', 'timetable']],
        'office' => ['Office manager', 'Students, staff, leave and the front desk', ['students', 'staff', 'front_office', 'certificates']],
    ];

    /** Optional feature a module belongs to (SchoolFeatures); off features can't be given. */
    public const PERMISSION_FEATURE = [
        'timetable' => 'timetable', 'exams' => 'exams', 'discipline' => 'discipline',
        'observations' => 'observations', 'certificates' => 'certificates', 'front_office' => 'front_office',
    ];

    public const PERMISSIONS = [
        'admissions' => ['Admissions', 'Enquiries, the online admission form and admitting students', 'admissions'],
        'students' => ['Students & families', 'Student records, families, import, promotion and parent logins', 'students'],
        'attendance' => ['Attendance', 'Attendance of every class', 'attendance'],
        'homework' => ['Diary & homework', 'Diary and homework of every class', 'homework'],
        'announcements' => ['Announcements', 'Notices to staff, parents or a class', 'communication'],
        'timetable' => ['Timetable', 'Periods, class timetables and substitutions', 'timetable'],
        'exams' => ['Exams & results', 'Exams, marks, report cards and result analysis', 'exams'],
        'fees' => ['Fees collection', 'Fee structure, vouchers, collection, receipts and defaulters', 'fees'],
        'expenses' => ['Expenses', 'School expenses and their receipts', 'fees'],
        'reports' => ['Reports', 'School reports', 'reports'],
        'staff' => ['Staff', 'Staff records, teacher logins, staff attendance and leave', null],
        'discipline' => ['Discipline', 'Discipline and merit records', null],
        'observations' => ['Class observations', 'Classroom visit notes', null],
        'certificates' => ['Certificates & ID cards', 'Leaving and character certificates, ID cards', 'certificates'],
        'front_office' => ['Front office', 'Visitors and complaints', null],
    ];

    protected function casts(): array
    {
        return [
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'permissions' => 'array',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function staff(): HasOne
    {
        return $this->hasOne(Staff::class);
    }

    /** Phone numbers are stored as their last 10 digits so "0300-1234567" and "+92 300 1234567" match. */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) >= 7 ? substr($digits, -10) : null;
    }

    /** Children a parent login can see. */
    public function children(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'guardian_student')->withTimestamps();
    }

    public function isParent(): bool
    {
        return $this->role === 'parent';
    }

    public function isPrincipal(): bool
    {
        return $this->role === 'principal';
    }

    public function isTeacher(): bool
    {
        return $this->role === 'teacher';
    }

    /** A module the principal gave this school admin (the principal has them all). */
    public function hasPermission(string $permission): bool
    {
        return $this->isPrincipal() || ($this->role === 'admin' && in_array($permission, $this->permissions ?? [], true));
    }

    /** Labels of the modules a school admin has, for lists. */
    public function permissionLabels(): array
    {
        return collect($this->permissions ?? [])->map(fn ($p) => self::PERMISSIONS[$p][0] ?? null)->filter()->values()->all();
    }

    /** Role and plan check, see App\Support\SchoolAccess. */
    public function allows(string $ability): bool
    {
        return SchoolAccess::allows($this, $ability);
    }

    /**
     * Sections whose students this user works with: null means every section (the principal and
     * school admins, whose modules already limit what they can do); a teacher gets the sections they
     * are class teacher of or teach in the timetable.
     *
     * @return list<int>|null
     */
    public function teachingSectionIds(): ?array
    {
        if (! $this->isTeacher()) {
            return null;
        }

        $staffId = $this->staff?->id;
        if (! $staffId) {
            return [];
        }

        return Section::query()->where('class_teacher_id', $staffId)->pluck('id')
            ->merge(TeachingAssignment::query()->where('staff_id', $staffId)->pluck('section_id'))
            ->merge(TimetableEntry::query()->where('staff_id', $staffId)->pluck('section_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Sections whose attendance a teacher takes: where they are the class teacher, and the sections
     * they teach that have no class teacher. One register per class, never two teachers on it.
     * Null: everyone else (limited by their modules).
     *
     * @return list<int>|null
     */
    public function attendanceSectionIds(): ?array
    {
        $ids = $this->teachingSectionIds();
        if ($ids === null || $ids === []) {
            return $ids;
        }
        $staffId = $this->staff?->id;

        return Section::query()->whereIn('id', $ids)
            ->where(fn ($q) => $q->where('class_teacher_id', $staffId)->orWhereNull('class_teacher_id'))
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Subjects this person may work on in a section (marks, diary): null means every subject —
     * for the principal and school admins, the section's class teacher, and a teacher given
     * "all subjects" of it. A subject teacher gets the subjects they teach there.
     *
     * @return list<int>|null
     */
    public function teachingSubjectIds(int $sectionId): ?array
    {
        if (! $this->isTeacher()) {
            return null;
        }
        $staffId = $this->staff?->id;
        if (! $staffId) {
            return [];
        }
        if (Section::query()->whereKey($sectionId)->where('class_teacher_id', $staffId)->exists()) {
            return null;
        }
        $assigned = TeachingAssignment::query()->where('staff_id', $staffId)->where('section_id', $sectionId)->pluck('subject_id');
        if ($assigned->contains(null)) {
            return null;
        }

        return $assigned->merge(TimetableEntry::query()->where('staff_id', $staffId)->where('section_id', $sectionId)->whereNotNull('subject_id')->pluck('subject_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** "Principal", "Teacher", or a school admin's job, e.g. "Fee manager". */
    public function roleLabel(): string
    {
        return $this->role === 'admin' && filled($this->job_title) ? $this->job_title : (self::ROLES[$this->role] ?? ucfirst($this->role));
    }
}
