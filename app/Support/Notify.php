<?php

namespace App\Support;

use App\Models\Student;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Puts a line under people's bell. The person who did it is never notified, and an unread line
 * about the same thing (same kind and link) is refreshed instead of repeated, so a busy
 * conversation or a re-saved diary shows once.
 */
class Notify
{
    /** @param  iterable<int>  $userIds */
    public static function users(iterable $userIds, string $kind, string $title, ?string $body = null, ?string $url = null): void
    {
        $school = current_school();
        $actor = auth('school')->id();
        $ids = collect($userIds)->map(fn ($id) => (int) $id)->filter(fn ($id) => $id && $id !== $actor)->unique()->values();
        if (! $school || $ids->isEmpty()) {
            return;
        }

        $title = mb_substr($title, 0, 160);
        $body = $body === null ? null : mb_substr(trim(preg_replace('/\s+/', ' ', $body)), 0, 255);
        $now = now();

        foreach ($ids->chunk(500) as $chunk) {
            // Refresh unread lines about the same thing; add the rest.
            $existing = UserNotification::query()->whereIn('user_id', $chunk)->where('kind', $kind)->where('url', $url)->whereNull('read_at')->pluck('user_id');
            if ($existing->isNotEmpty()) {
                UserNotification::query()->whereIn('user_id', $existing)->where('kind', $kind)->where('url', $url)->whereNull('read_at')
                    ->update(['title' => $title, 'body' => $body, 'created_at' => $now, 'updated_at' => $now]);
            }
            $new = $chunk->diff($existing);
            if ($new->isNotEmpty()) {
                DB::table('user_notifications')->insert($new->map(fn ($id) => [
                    'school_id' => $school->id, 'user_id' => $id, 'kind' => $kind, 'title' => $title, 'body' => $body,
                    'url' => $url, 'created_at' => $now, 'updated_at' => $now,
                ])->values()->all());
            }
        }
    }

    /**
     * Each child's parent logins: one line per parent and child, linking to that child's page.
     *
     * @param  Collection<int, Student>|iterable<int>  $students  students or their ids
     */
    public static function parentsOf(iterable $students, string $kind, callable $title, ?string $body = null, string $part = ''): void
    {
        $ids = collect($students)->map(fn ($s) => $s instanceof Student ? $s->id : (int) $s)->unique();
        if ($ids->isEmpty()) {
            return;
        }
        $kids = Student::query()->whereIn('id', $ids)->with(['guardians' => fn ($q) => $q->where('is_active', true)])->get();
        foreach ($kids as $kid) {
            if ($kid->guardians->isNotEmpty()) {
                self::users($kid->guardians->pluck('id'), $kind, $title($kid), $body, route('school.parent.child', $kid, false).($part ? '#'.$part : ''));
            }
        }
    }

    /** Signed-in people who may do something (an ability, e.g. "approvals"), for alerts like a leave request. */
    public static function whoCan(string $ability): Collection
    {
        return User::query()->where('is_active', true)->where('role', '!=', 'parent')->get()->filter(fn (User $u) => $u->allows($ability))->pluck('id');
    }
}
