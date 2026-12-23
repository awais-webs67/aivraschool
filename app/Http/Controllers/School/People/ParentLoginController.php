<?php

namespace App\Http\Controllers\School\People;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\Student;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Gives a parent a portal login for a student and the rest of their family.
 * A parent who already has a login with the same phone is simply linked.
 */
class ParentLoginController extends Controller
{
    public function store(Request $request, Student $student): RedirectResponse
    {
        $children = $student->siblings()->where('status', 'active')->push($student);

        return $this->link($request, $children, $student->name, $student);
    }

    /** From the family page: the login sees every studying child of the family. */
    public function storeForFamily(Request $request, Family $family): RedirectResponse
    {
        $children = $family->activeStudents()->get();
        if ($children->isEmpty()) {
            return back()->with('error', 'This family has no studying children.');
        }

        return $this->link($request, $children, 'family '.$family->code, $family);
    }

    /** @param  Collection<int, Student>  $children */
    protected function link(Request $request, Collection $children, string $for, Student|Family $subject): RedirectResponse
    {
        $schoolId = current_school()->id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'password' => ['nullable', Password::min(8)->letters()->numbers()],
        ]);
        $phone = User::normalizePhone($data['phone']);
        if (! $phone) {
            return back()->withInput()->withErrors(['phone' => 'Enter a full phone number.']);
        }

        $parent = User::query()->where('phone', $phone)->first();
        if ($parent && ! $parent->isParent()) {
            return back()->withInput()->withErrors(['phone' => 'A staff login already uses this phone number.']);
        }
        if (! $parent && blank($data['password'] ?? null)) {
            return back()->withInput()->withErrors(['password' => 'Choose a password for the new login.']);
        }
        if (filled($data['email'] ?? null) && User::query()->where('email', Str::lower($data['email']))->when($parent, fn ($q) => $q->whereKeyNot($parent->id))->exists()) {
            return back()->withInput()->withErrors(['email' => 'Another login already uses this email.']);
        }

        $fields = ['name' => $data['name'], 'phone' => $phone, 'email' => filled($data['email'] ?? null) ? Str::lower($data['email']) : $parent?->email, 'role' => 'parent', 'is_active' => true];
        if (filled($data['password'] ?? null)) {
            $fields['password'] = $data['password'];
        }

        $parent ? $parent->update($fields) : $parent = User::create($fields);

        $parent->children()->syncWithoutDetaching($children->pluck('id')->all());
        Activity::log('student.parent_login', "Parent login for {$for} ({$parent->name})", $subject);

        return back()->with('success', "{$parent->name} can now sign in with phone {$data['phone']}".(filled($data['password'] ?? null) ? ' and the password you set.' : '.'));
    }

    public function destroy(Student $student, User $parent): RedirectResponse
    {
        abort_unless($parent->isParent(), 404);
        $parent->children()->detach($student->id);

        if (! $parent->children()->exists()) {
            $parent->update(['is_active' => false]);
        }

        return back()->with('success', "{$parent->name} can no longer see {$student->name}.");
    }
}
