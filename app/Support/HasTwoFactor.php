<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Two-step sign-in (authenticator app code) for a login model with the columns
 * two_factor_secret (encrypted), two_factor_recovery_codes (encrypted array) and two_factor_confirmed_at.
 */
trait HasTwoFactor
{
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /** Use a one-time recovery code (it is removed so it can't be used twice). */
    public function useRecoveryCode(string $code): bool
    {
        $codes = $this->two_factor_recovery_codes ?? [];
        $code = strtoupper(trim($code));

        if (! in_array($code, $codes, true)) {
            return false;
        }

        $this->forceFill(['two_factor_recovery_codes' => array_values(array_diff($codes, [$code]))])->save();

        return true;
    }

    /** @return list<string> 8 codes like "K7QX-M2PD" */
    public static function newRecoveryCodes(): array
    {
        return collect(range(1, 8))->map(fn () => strtoupper(Str::random(4).'-'.Str::random(4)))->all();
    }
}
