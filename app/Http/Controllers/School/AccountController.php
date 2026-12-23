<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureUserBelongsToSchool;
use App\Models\User;
use App\Support\Activity;
use App\Support\PasswordRules;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * My account: anyone signed in to a school portal can change their own name, phone and password.
 */
class AccountController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user('school');

        return view('school.account', [
            'user' => $user,
            'pendingSecret' => $user->two_factor_secret && ! $user->two_factor_confirmed_at ? $user->two_factor_secret : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user('school');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $phone = User::normalizePhone($data['phone'] ?? null);
        if ($phone && User::query()->where('phone', $phone)->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['phone' => 'Another login already uses this phone number.']);
        }
        if ($user->isParent() && ! $phone) {
            throw ValidationException::withMessages(['phone' => 'Parents sign in with their phone, so it cannot be empty.']);
        }

        $user->update(['name' => $data['name'], 'phone' => $phone]);

        return back()->with('success', 'Saved.');
    }

    /** Changes the person's own password (they need the current one). */
    public function password(Request $request): RedirectResponse
    {
        $user = $request->user('school');
        $request->validate([
            'current_password' => ['required', 'current_password:school'],
            'password' => ['required', 'confirmed', PasswordRules::school()],
        ], ['current_password.current_password' => 'Your current password is not right.']);

        $user->update(['password' => $request->input('password')]);
        // Other devices are signed out on their next page; this one stays signed in.
        $request->session()->regenerate();
        $request->session()->put('school_password', EnsureUserBelongsToSchool::passwordStamp($user->fresh()));
        Activity::log('account.password', 'Changed their password');

        return back()->with('success', 'Password changed. Other devices were signed out.');
    }

    /** Starts two-step sign-in: shows a QR code to scan; it is on once a code is confirmed. */
    public function enableTwoFactor(Request $request): RedirectResponse
    {
        abort_if($request->user('school')->isParent(), 403);
        $request->validate(['password' => ['required', 'current_password:school']], ['password.current_password' => 'Your password is not right.']);
        $request->user('school')->forceFill(['two_factor_secret' => Totp::generateSecret(), 'two_factor_confirmed_at' => null])->save();

        return back()->with('success', 'Scan the QR code with your authenticator app, then enter the 6-digit code.');
    }

    public function confirmTwoFactor(Request $request): RedirectResponse
    {
        $user = $request->user('school');
        $data = $request->validate(['code' => ['required', 'digits:6']]);

        if (! $user->two_factor_secret || ! Totp::verify($user->two_factor_secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Use the current code from your app.']);
        }

        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => User::newRecoveryCodes()])->save();
        Activity::log('account.two_factor_on', 'Turned on two-step sign-in');

        return back()->with('success', 'Two-step sign-in is on. Keep your recovery codes somewhere safe.')->with('show_codes', true);
    }

    public function disableTwoFactor(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password:school']], ['password.current_password' => 'Your password is not right.']);
        $request->user('school')->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        Activity::log('account.two_factor_off', 'Turned off two-step sign-in');

        return back()->with('success', 'Two-step sign-in is off.');
    }
}
