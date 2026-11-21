<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     * The users table keeps the hash in password_hash (the model casts it to a bcrypt hash).
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => __('Your account is not active. Contact your administrator.')]);
        }

        $user->forceFill([
            'password_hash' => $input['password'],
            'password_changed_at' => now(),
            'must_change_password' => false,
            'failed_attempts' => 0,
            'locked_until' => null,
        ])->save();
    }
}
