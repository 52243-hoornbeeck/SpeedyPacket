<?php

namespace App\Actions\Fortify;

use Closure;
use Illuminate\Validation\Rules\Password;

trait PasswordValidationRules
{
    // Bcrypt verwerkt maximaal 72 bytes; controleer ook de bevestiging.
    protected function passwordRules(): array
    {
        return [
            'required',
            'string',
            Password::min(12),
            'confirmed',
            function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('Het wachtwoord mag maximaal 72 bytes bevatten.');
                }
            },
        ];
    }
}
