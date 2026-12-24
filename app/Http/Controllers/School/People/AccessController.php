<?php

namespace App\Http\Controllers\School\People;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Activity;
use App\Support\PasswordRules;
use App\Support\SchoolFeatures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admins & access: the principal creates school admins and chooses the modules each one may use.
 * Teacher logins are given from their staff record; parent logins from the student or family.
 */
class AccessController extends Controller
{
    public function index(): View
    {
        $users = User::query()->whereIn('role', ['principal', 'admin', 'teacher'])->with('staff')->orderBy('name')->get()->groupBy('role');

        return view('school.access.index', [
            'principals' => $users['principal'] ?? collect(),
            'admins' => $users['admin'] ?? collect(),
            'teachers' => $users['teacher'] ?? collect(),
            'modules' => self::modules(),
        ]);
    }

    public function create(): View
    {
        return view('school.access.form', ['admin' => new User(['is_active' => true, 'permissions' => []]), 'modules' => self::modules()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $admin = User::create($data + ['role' => 'admin']);
        Activity::log('access.admin_created', "Made school admin {$admin->name} with ".$this->describe($admin), $admin);

        return redirect()->route('school.access.index')->with('success', "{$admin->name} can now sign in with {$admin->email}.");
    }

    public function edit(User $user): View
    {
        abort_unless($user->role === 'admin', 404);

        return view('school.access.form', ['admin' => $user, 'modules' => self::modules()]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'admin', 404);

        $before = $this->describe($user);
        $user->update($this->validated($request, $user));
        Activity::log('access.admin_updated', "Changed {$user->name}'s access: {$before} → ".$this->describe($user).($user->is_active ? '' : ' (switched off)'), $user);

        return redirect()->route('school.access.index')->with('success', $user->is_active ? "{$user->name}'s access saved." : "{$user->name} can no longer sign in.");
    }

    /**
     * Modules the principal can give, with whether the school's plan includes them.
     *
     * @return array<string, array{label: string, hint: string, available: bool}>
     */
    public static function modules(): array
    {
        $school = current_school();

        return collect(User::PERMISSIONS)->map(function ($m, $key) use ($school) {
            $inPlan = $m[2] === null || $school->hasModule($m[2]);
            $featureOn = ! isset(User::PERMISSION_FEATURE[$key]) || SchoolFeatures::on(User::PERMISSION_FEATURE[$key], $school);

            return [
                'label' => $m[0], 'available' => $inPlan && $featureOn,
                'hint' => ! $inPlan ? 'Not in your plan. Ask AivraSol to upgrade.' : (! $featureOn ? 'Turned off in School setup → Features.' : $m[1]),
            ];
        })->all();
    }

    protected function validated(Request $request, ?User $admin = null): array
    {
        $schoolId = current_school()->id;
        $available = array_keys(array_filter(self::modules(), fn ($m) => $m['available']));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->where('school_id', $schoolId)->ignore($admin)],
            'phone' => ['nullable', 'string', 'max:30'],
            'job_title' => ['nullable', 'string', 'max:60'],
            'password' => [$admin ? 'nullable' : 'required', PasswordRules::school()],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in($available)],
            'is_active' => ['nullable', 'boolean'],
        ], ['email.unique' => 'Another login already uses this email.', 'permissions.*.in' => 'Choose only modules your plan includes.']);

        // A phone can also be used to sign in, so two logins may not share one.
        $phone = User::normalizePhone($data['phone'] ?? null);
        if ($phone && User::query()->where('phone', $phone)->when($admin, fn ($q) => $q->whereKeyNot($admin->id))->exists()) {
            throw ValidationException::withMessages(['phone' => 'Another login already uses this phone number.']);
        }

        $fields = [
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'phone' => $phone,
            'job_title' => filled($data['job_title'] ?? null) ? trim($data['job_title']) : null,
            'permissions' => array_values(array_intersect(array_keys(User::PERMISSIONS), $data['permissions'] ?? [])),
            'is_active' => $request->boolean('is_active', $admin === null),
        ];

        if (filled($data['password'] ?? null)) {
            $fields['password'] = $data['password'];
        }

        return $fields;
    }

    protected function describe(User $admin): string
    {
        return $admin->permissionLabels() ? implode(', ', $admin->permissionLabels()) : 'no modules';
    }
}
