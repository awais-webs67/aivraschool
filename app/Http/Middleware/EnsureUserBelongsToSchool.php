<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * All schools share one domain and one session cookie. If a user signed in to
 * school A opens a school B page, sign them out and send them to B's login.
 * A user whose login was switched off is signed out on their next page.
 */
class EnsureUserBelongsToSchool
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('school')->user();

        // Also ends the session of someone whose login was switched off, or whose password was changed
        // since they signed in (on another device, or reset by the principal or AivraSol).
        $passwordChanged = false;
        if ($user) {
            $stamp = self::passwordStamp($user);
            $saved = (string) $request->session()->get('school_password');
            // Saved for someone else (another login in this browser, or "login as school"): start afresh.
            if (! str_starts_with($saved, $user->id.':')) {
                $request->session()->put('school_password', $stamp);
            } else {
                $passwordChanged = ! hash_equals($saved, $stamp);
            }
        }

        if ($user && ($user->school_id !== app(CurrentSchool::class)->id() || ! ($user->is_active ?? true) || $passwordChanged)) {
            Auth::guard('school')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('school.login');
        }

        return $next($request);
    }

    /** A short fingerprint of the user's password hash, kept in their session to notice changes. */
    public static function passwordStamp(User $user): string
    {
        return $user->id.':'.hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key'));
    }
}
