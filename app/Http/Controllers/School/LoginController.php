<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureUserBelongsToSchool;
use App\Models\User;
use App\Support\Activity;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('school.auth.login', ['school' => current_school()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string'],
        ], [], ['email' => 'email or phone']);

        // Staff sign in with their email; parents may use their phone number instead.
        $login = trim($data['email']);
        $credentials = str_contains($login, '@')
            ? ['email' => Str::lower($login), 'password' => $data['password']]
            : ['phone' => User::normalizePhone($login) ?? $login, 'password' => $data['password']];

        // Two limits: 5 tries a minute from one device, and 10 tries in 15 minutes for one account from anywhere.
        $key = 'school-login:'.current_school()->id.'|'.Str::lower($login).'|'.$request->ip();
        $accountKey = 'school-login-account:'.current_school()->id.'|'.Str::lower($login);

        foreach ([[$key, 5], [$accountKey, 10]] as [$limit, $max]) {
            if (RateLimiter::tooManyAttempts($limit, $max)) {
                throw ValidationException::withMessages([
                    'email' => 'Too many sign-in attempts. Try again in '.ceil(RateLimiter::availableIn($limit) / 60).' minutes.',
                ]);
            }
        }

        if (! Auth::guard('school')->attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            RateLimiter::hit($accountKey, 15 * 60);

            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        RateLimiter::clear($key);
        RateLimiter::clear($accountKey);
        $user = Auth::guard('school')->user();

        // Two-step sign-in: nobody is signed in until the app code is right.
        if ($user->hasTwoFactor()) {
            Auth::guard('school')->logout();
            $request->session()->regenerate();
            $request->session()->put('school_two_factor', ['id' => $user->id, 'remember' => $request->boolean('remember'), 'at' => now()->timestamp]);

            return redirect()->route('school.two-factor');
        }

        return $this->signedIn($request, $user);
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('school.auth.two-factor', ['school' => current_school()]) : redirect()->route('school.login');
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $this->pending($request);
        if (! $user) {
            return redirect()->route('school.login');
        }

        $key = 'school-two-factor:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many wrong codes. Try again in '.ceil(RateLimiter::availableIn($key) / 60).' minutes.']);
        }

        $code = trim($data['code']);
        if (! Totp::verify($user->two_factor_secret, $code) && ! (strlen($code) > 6 && $user->useRecoveryCode($code))) {
            RateLimiter::hit($key, 300);

            throw ValidationException::withMessages(['code' => 'That code is not right. Use the current code from your authenticator app.']);
        }

        RateLimiter::clear($key);
        $remember = (bool) $request->session()->pull('school_two_factor')['remember'];
        Auth::guard('school')->login($user, $remember);

        return $this->signedIn($request, $user);
    }

    /** The person who passed the password step in the last 10 minutes and still needs their code. */
    protected function pending(Request $request): ?User
    {
        $pending = $request->session()->get('school_two_factor');
        if (! $pending || $pending['at'] < now()->subMinutes(10)->timestamp) {
            $request->session()->forget('school_two_factor');

            return null;
        }

        $user = User::query()->whereKey($pending['id'])->where('is_active', true)->first();

        return $user?->hasTwoFactor() ? $user : null;
    }

    protected function signedIn(Request $request, User $user): RedirectResponse
    {
        $request->session()->regenerate();
        $request->session()->put('school_password', EnsureUserBelongsToSchool::passwordStamp($user));
        Auth::guard('school')->user()->forceFill(['last_login_at' => now()])->save();
        Activity::log('login.school', 'Signed in to the school portal');

        return redirect()->intended(route('school.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        if ($request->session()->has('impersonator')) {
            return app(ImpersonationController::class)->leave($request);
        }

        Auth::guard('school')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('school.login');
    }
}
