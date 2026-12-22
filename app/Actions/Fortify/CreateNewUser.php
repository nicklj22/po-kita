<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    private const MAX_PER_HOUR = 5;

    /**
     * Validate and create a newly registered user, at most five an hour from one IP address.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        // Counted before the account exists, so sign-ups sent at the same moment cannot all slip under the limit.
        if (RateLimiter::hit('sign-up:'.request()->ip(), 3600) > self::MAX_PER_HOUR) {
            throw ValidationException::withMessages(['email' => __('Too many new accounts from this network. Try again later.')]);
        }

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);
    }
}
