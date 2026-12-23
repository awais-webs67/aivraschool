<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * One place for password rules. The server checks them; the same rules are written on password
 * fields (data-rules) so the form shows each rule ticking off while the person types.
 */
class PasswordRules
{
    /** School logins: principal, admins, teachers and parents. */
    public const SCHOOL = 'min:8 letter number';

    /** AivraSol team (Super Admin panel). */
    public const PLATFORM = 'min:10 letter number';

    public static function school(): Password
    {
        return Password::min(8)->letters()->numbers();
    }

    public static function platform(): Password
    {
        return Password::min(10)->letters()->numbers();
    }
}
