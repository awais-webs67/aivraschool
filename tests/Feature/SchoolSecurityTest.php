<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PasswordRules;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_send_security_headers(): void
    {
        $this->fullSchool();

        $headers = $this->get($this->portal('login'))->assertOk()->headers;
        $this->assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $headers->get('X-Frame-Options'));
        $this->assertStringContainsString("object-src 'none'", (string) $headers->get('Content-Security-Policy'));
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]+'/", (string) $headers->get('Content-Security-Policy'));
    }

    public function test_principal_turns_on_two_step_sign_in_and_needs_the_code(): void
    {
        $school = $this->fullSchool();
        $principal = $this->actingAsRole($school);

        $this->post($this->portal('account/two-factor'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post($this->portal('account/two-factor'), ['password' => 'secret-pass-1'])->assertSessionHas('success');
        $secret = $principal->fresh()->two_factor_secret;
        $this->post($this->portal('account/two-factor/confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post($this->portal('account/two-factor/confirm'), ['code' => Totp::code($secret)])->assertSessionHas('show_codes');
        $this->assertTrue($principal->fresh()->hasTwoFactor());

        // Signing in: the password alone is not enough.
        $this->post($this->portal('logout'));
        $this->post($this->portal('login'), ['email' => $principal->email, 'password' => 'secret-pass-1'])->assertRedirect($this->portal('login/code'));
        $this->assertGuest('school');
        $this->get($this->portal('dashboard'))->assertRedirect($this->portal('login'));
        $this->post($this->portal('login/code'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest('school');
        $this->post($this->portal('login/code'), ['code' => Totp::code($secret)])->assertRedirect($this->portal('dashboard'));
        $this->assertAuthenticatedAs($principal->fresh(), 'school');

        // A recovery code works once.
        $code = $principal->fresh()->two_factor_recovery_codes[0];
        $this->post($this->portal('logout'));
        $this->post($this->portal('login'), ['email' => $principal->email, 'password' => 'secret-pass-1']);
        $this->post($this->portal('login/code'), ['code' => $code])->assertRedirect($this->portal('dashboard'));
        $this->assertNotContains($code, $principal->fresh()->two_factor_recovery_codes);

        // Parents don't get two-step sign-in.
        $parent = $school->run(fn () => User::create(['name' => 'P', 'phone' => '3001112222', 'password' => 'secret-pass-1', 'role' => 'parent']));
        $this->actingAs($parent, 'school');
        $this->post($this->portal('account/two-factor'), ['password' => 'secret-pass-1'])->assertForbidden();
    }

    public function test_a_new_password_signs_the_account_out_on_other_devices(): void
    {
        $school = $this->fullSchool();
        $admin = $this->actingAsAdmin($school, ['fees']);
        $this->get($this->portal('fees'))->assertOk();

        // The principal resets the admin's password: the admin's open session ends.
        $school->run(fn () => $admin->fresh()->update(['password' => 'brand-new-pass-1']));
        $this->actingAs($admin->fresh(), 'school');
        $this->get($this->portal('fees'))->assertRedirect($this->portal('login'));
    }

    public function test_one_account_is_locked_after_ten_wrong_passwords_from_any_device(): void
    {
        $school = $this->fullSchool();
        $principal = User::withoutGlobalScopes()->where('school_id', $school->id)->where('role', 'principal')->firstOrFail();

        foreach (range(1, 10) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->post($this->portal('login'), ['email' => $principal->email, 'password' => 'nope']);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])->post($this->portal('login'), ['email' => $principal->email, 'password' => 'secret-pass-1'])
            ->assertSessionHasErrors(['email' => 'Too many sign-in attempts. Try again in 15 minutes.']);
        $this->assertGuest('school');
    }

    public function test_password_fields_show_the_same_rules_the_server_checks(): void
    {
        $school = $this->fullSchool();
        $this->actingAsRole($school);

        $this->get($this->portal('account'))->assertOk()
            ->assertSee('data-rules="'.PasswordRules::SCHOOL.'"', false)
            ->assertSee('data-match="password"', false);
        $this->get($this->portal('access/admins/create'))->assertSee('data-rules="min:8 letter number"', false);

        // What the form shows as a rule is what the server enforces.
        $this->put($this->portal('account/password'), ['current_password' => 'secret-pass-1', 'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh'])->assertSessionHasErrors('password');
        $this->put($this->portal('account/password'), ['current_password' => 'secret-pass-1', 'password' => 'abc12', 'password_confirmation' => 'abc12'])->assertSessionHasErrors('password');
        $this->put($this->portal('account/password'), ['current_password' => 'secret-pass-1', 'password' => 'abcdefg1', 'password_confirmation' => 'abcdefg1'])->assertSessionHasNoErrors();
    }
}
