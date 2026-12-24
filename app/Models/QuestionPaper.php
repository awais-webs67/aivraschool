<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A question paper: sections of questions with their right answers, written by a teacher,
 * approved by the principal or an exams admin, then printed with its answer key.
 *
 * Who can see it: its author and the people who approve papers. It is confidential until printed.
 * Who can change it: its author while it is a draft or sent back, and the approvers until they approve it.
 * Approved papers are locked; an approver can reopen one (logged).
 */
class QuestionPaper extends Model
{
    use BelongsToSchool;

    protected $guarded = ['id', 'school_id'];

    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Waiting for approval', 'returned' => 'Sent back', 'approved' => 'Approved'];

    public const LANGUAGES = ['en' => 'English', 'ur' => 'Urdu (right to left)'];

    /** Layout of the printed paper. A school sets its own defaults under Paper design; each paper can change them. */
    public const DEFAULT_SETTINGS = [
        'header' => 'classic',      // classic | boxed | compact
        'show_logo' => true,
        'fields' => ['name', 'roll_no', 'section', 'date'],
        'font_size' => 13,          // 12 | 13 | 14 px on paper
        'mcq_columns' => 2,         // 1 | 2 | 4
        'show_marks' => true,       // marks at the right of each question
        'sets' => 1,                // 1 to 3 sets (A, B, C) with MCQs in a different order
        'objective_separate' => false, // print Section A (objective) on its own sheet
        'footer' => 'Best of luck!',
    ];

    public const HEADER_FIELDS = ['name' => 'Student name', 'roll_no' => 'Roll no.', 'section' => 'Class / section', 'date' => 'Date', 'father' => "Father's name", 'signature' => "Invigilator's signature"];

    protected function casts(): array
    {
        return [
            'paper_date' => 'date',
            'settings' => 'array',
            'total_marks' => 'decimal:2',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(PaperSection::class)->orderBy('position')->orderBy('id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(PaperQuestion::class);
    }

    /** Layout settings: the school's defaults, then this paper's own choices. */
    public function layout(): array
    {
        return array_replace(self::DEFAULT_SETTINGS, (array) current_school()?->setting('papers.style', []), (array) ($this->settings ?? []));
    }

    /** Words printed on the paper, in the paper's language. */
    public function printWords(): array
    {
        return $this->isUrdu() ? [
            'time' => 'وقت', 'minutes' => 'منٹ', 'total' => 'کل نمبر', 'class' => 'جماعت', 'subject' => 'مضمون', 'set' => 'پرچہ',
            'instructions' => 'ہدایات', 'true' => 'درست', 'false' => 'غلط', 'a' => 'کالم الف', 'b' => 'کالم ب', 'key' => 'جوابات (حل شدہ پرچہ)',
            'q' => 'سوال', 'answer' => 'جواب', 'marks' => 'نمبر', 'date' => 'تاریخ',
            'fields' => ['name' => 'نام طالب علم', 'roll_no' => 'رول نمبر', 'section' => 'جماعت / سیکشن', 'date' => 'تاریخ', 'father' => 'والد کا نام', 'signature' => 'دستخط نگران'],
        ] : [
            'time' => 'Time allowed', 'minutes' => 'minutes', 'total' => 'Total marks', 'class' => 'Class', 'subject' => 'Subject', 'set' => 'Set',
            'instructions' => 'Instructions', 'true' => 'True', 'false' => 'False', 'a' => 'Column A', 'b' => 'Column B', 'key' => 'Answer key',
            'q' => 'Q', 'answer' => 'Answer', 'marks' => 'Marks', 'date' => 'Date',
            'fields' => self::HEADER_FIELDS,
        ];
    }

    /** "2 h 30 min", "45 minutes" or "۹۰ منٹ"-style text for the time allowed. */
    public function durationLabel(): ?string
    {
        $m = $this->duration_minutes;
        if (! $m) {
            return null;
        }
        if ($this->isUrdu()) {
            return $m.' منٹ';
        }

        return $m >= 60 ? intdiv($m, 60).' h'.($m % 60 ? ' '.($m % 60).' min' : '') : $m.' minutes';
    }

    /** The closing line, in Urdu on an Urdu paper when the school kept the English default. */
    public function footerLine(): ?string
    {
        $footer = $this->layout()['footer'];

        return $this->isUrdu() && $footer === self::DEFAULT_SETTINGS['footer'] ? 'نیک تمنائیں!' : $footer;
    }

    public function isUrdu(): bool
    {
        return $this->language === 'ur';
    }

    public function isLocked(): bool
    {
        return $this->status === 'approved';
    }

    /** Papers this person may open: approvers see every paper that was sent to them, teachers their own. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->allows('papers.approve')) {
            $query->where('created_by', $user->id);
        }
    }

    public function canView(User $user): bool
    {
        return $this->created_by === $user->id || $user->allows('papers.approve');
    }

    public function canEdit(User $user): bool
    {
        if ($this->isLocked()) {
            return false;
        }

        return $user->allows('papers.approve') || ($this->created_by === $user->id && in_array($this->status, ['draft', 'returned'], true));
    }

    /** Most marks a student can score: all questions, or the N highest in an "attempt any N" section. */
    public function recalculateTotal(): void
    {
        $total = $this->sections()->with('questions')->get()->sum(fn (PaperSection $s) => $s->maxMarks());
        $this->forceFill(['total_marks' => round($total, 2)])->saveQuietly();
    }

    public function statusBadge(): string
    {
        return ['draft' => 'badge-neutral', 'submitted' => 'badge-warning', 'returned' => 'badge-danger', 'approved' => 'badge-success'][$this->status] ?? 'badge-neutral';
    }
}
