<?php

namespace App\Http\Middleware;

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

        // Also ends the session of someone whose login was switched off.
        if ($user && ($user->school_id !== app(CurrentSchool::class)->id() || ! ($user->is_active ?? true))) {
            Auth::guard('school')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('school.login');
        }

        return $next($request);
    }
}
