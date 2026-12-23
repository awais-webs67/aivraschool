<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * Messages between a child's parents and one teacher. Every parent login linked to the child
 * takes part; the principal can read every conversation.
 */
class Conversation extends Model
{
    use BelongsToSchool;

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    /** Conversations a person takes part in (the principal can open all of them). */
    public function scopeFor(Builder $query, User $user): void
    {
        match (true) {
            $user->isPrincipal() => null,
            $user->isTeacher() => $query->where('teacher_id', $user->id),
            $user->isParent() => $query->whereIn('student_id', $user->children()->select('students.id')),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function involves(User $user): bool
    {
        return match (true) {
            $user->isPrincipal() => true,
            $user->isTeacher() => $this->teacher_id === $user->id,
            $user->isParent() => $user->children()->whereKey($this->student_id)->exists(),
            default => false,
        };
    }

    /** Messages the person has not read yet, by conversation id. */
    public static function unreadCounts(User $user): array
    {
        return Message::query()
            ->whereIn('conversation_id', static::query()->for($user)->select('id'))
            ->where(fn ($q) => $q->whereNull('sender_id')->orWhere('sender_id', '!=', $user->id))
            ->where('id', '>', DB::raw('coalesce((select last_read_message_id from conversation_reads where conversation_reads.conversation_id = messages.conversation_id and conversation_reads.user_id = '.(int) $user->id.'), 0)'))
            ->groupBy('conversation_id')->selectRaw('conversation_id, count(*) as n')->pluck('n', 'conversation_id')->map(fn ($n) => (int) $n)->all();
    }

    public function markRead(User $user): void
    {
        $last = (int) $this->messages()->max('id');
        DB::table('conversation_reads')->updateOrInsert(
            ['conversation_id' => $this->id, 'user_id' => $user->id],
            ['last_read_message_id' => $last, 'updated_at' => now(), 'created_at' => now()],
        );
    }
}
