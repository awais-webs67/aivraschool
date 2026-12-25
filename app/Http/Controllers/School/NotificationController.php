<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The bell: everyone's own notifications. */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('school.notifications.index', [
            'notifications' => UserNotification::query()->where('user_id', $request->user('school')->id)->latest('id')->paginate(30),
        ]);
    }

    /** Opens what a notification is about and marks it read. */
    public function open(Request $request, UserNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $request->user('school')->id, 404);
        $notification->read_at ??= now();
        $notification->save();

        // Only links inside the portal (they are stored as paths)
        $url = (string) $notification->url;

        return $url !== '' && str_starts_with($url, '/') && ! str_starts_with($url, '//')
            ? redirect()->to($url)
            : redirect()->route('school.notifications.index');
    }

    public function readAll(Request $request): RedirectResponse
    {
        UserNotification::query()->where('user_id', $request->user('school')->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('success', 'All caught up.');
    }

    /** Unread count for the bell, checked every minute while the page is open. */
    public function count(Request $request): JsonResponse
    {
        return response()->json(['unread' => self::unread($request->user('school')->id)]);
    }

    /** Opening the page a notification is about counts as reading it (any part of that page). */
    public static function seen(int $userId, string $path): void
    {
        UserNotification::query()->where('user_id', $userId)->whereNull('read_at')
            ->where(fn ($q) => $q->where('url', $path)->orWhere('url', 'like', $path.'#%'))
            ->update(['read_at' => now()]);
    }

    public static function unread(int $userId): int
    {
        return UserNotification::query()->where('user_id', $userId)->whereNull('read_at')->count();
    }
}
