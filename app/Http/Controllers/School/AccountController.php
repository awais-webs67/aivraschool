<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Activity;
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
        return view('school.account', ['user' => $request->user('school')]);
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
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], ['current_password.current_password' => 'Your current password is not right.']);

        $user->update(['password' => $request->input('password')]);
        $request->session()->regenerate();
        Activity::log('account.password', 'Changed their password');

        return back()->with('success', 'Password changed.');
    }
}
