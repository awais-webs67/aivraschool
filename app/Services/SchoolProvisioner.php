<?php

namespace App\Services;

use App\Enums\SchoolStatus;
use App\Models\AcademicSession;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Creates a new school: its record, its principal (owner) account, the current
 * academic session, and the trial or first subscription — all in one transaction, in the shared database.
 */
class SchoolProvisioner
{
    public function __construct(protected SubscriptionManager $subscriptions) {}

    /**
     * @param  array{name:string, slug:string, email?:?string, phone?:?string, city?:?string, country?:?string, currency?:?string, address?:?string, principal_name?:?string, notes?:?string}  $school
     * @param  array{name:string, email:string, password:string}  $admin  password may be plain or already hashed (registrations)
     * @param  array{mode:string, trial_days?:?int, starts_at?:?string, amount?:?float, student_count?:?int, payment_status?:?string, payment_method?:?string, payment_reference?:?string}  $billing
     */
    public function create(array $school, Plan $plan, array $admin, array $billing, ?int $createdBy = null): School
    {
        $isTrial = ($billing['mode'] ?? 'trial') === 'trial';
        $trialDays = (int) ($billing['trial_days'] ?? $plan->trial_days);

        return DB::transaction(function () use ($school, $plan, $admin, $billing, $createdBy, $isTrial, $trialDays) {
            $model = School::create(Arr::only($school, [
                'name', 'slug', 'email', 'phone', 'city', 'country', 'currency', 'address', 'notes', 'photo_path', 'student_count',
                'principal_name', 'principal_email', 'principal_phone', 'principal_national_id', 'principal_qualification',
                'principal_address', 'principal_bio', 'principal_photo_path', 'ai_requests_limit',
            ]) + [
                'plan_id' => $plan->id,
                'status' => $isTrial ? SchoolStatus::Trial : SchoolStatus::Active,
                'trial_ends_at' => $isTrial ? now()->addDays($trialDays)->endOfDay() : null,
            ]);

            $model->run(function () use ($admin) {
                User::create([
                    'name' => $admin['name'],
                    'email' => strtolower($admin['email']),
                    'password' => $admin['password'],
                    'role' => 'principal',
                ]);

                // Start the school with this year's session so it can be used right away.
                AcademicSession::create(AcademicSession::suggestFor(now()) + ['is_current' => true]);
            });

            if (! $isTrial) {
                $this->subscriptions->assign($model, $plan, [
                    'starts_at' => $billing['starts_at'] ?? now()->toDateString(),
                    'student_count' => $billing['student_count'] ?? null,
                    'amount' => $billing['amount'] ?? null,
                    'coupon_code' => $billing['coupon_code'] ?? null,
                    'breakdown' => $billing['breakdown'] ?? null,
                    'strict_coupon' => $billing['strict_coupon'] ?? true,
                    'payment_status' => $billing['payment_status'] ?? 'unpaid',
                    'payment_method' => $billing['payment_method'] ?? null,
                    'payment_reference' => $billing['payment_reference'] ?? null,
                ], $createdBy);
            }

            return $model->refresh();
        });
    }
}
