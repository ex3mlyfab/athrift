<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\SavingsPlan;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'monthly_savings_commitment' => ['required', 'numeric', 'min:0'],
        ])->validate();

        $user = User::create([
            'first_name' => $input['first_name'],
            'middle_name' => $input['middle_name'] ?? null,
            'last_name' => $input['last_name'],
            'ippis_no' => $input['ippis_no'] ?? null,
            'email' => $input['email'],
            'password' => $input['password'],
        ]);

        $defaultPlan = SavingsPlan::where('is_default', true)->first();
        if ($defaultPlan) {
            $account = $user->savingsAccounts()->create([
                'savings_plan_id' => $defaultPlan->id,
                'balance' => 0,
                'status' => 'active',
                'maturity_date' => null,
            ]);

            $account->recurringDebits()->create([
                'amount' => $input['monthly_savings_commitment'],
                'frequency' => 'monthly',
                'next_run_date' => now()->addMonth(),
                'status' => 'active',
            ]);
        }

        return $user;
    }
}
