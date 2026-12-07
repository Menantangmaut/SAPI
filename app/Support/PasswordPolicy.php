<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

class PasswordPolicy
{
    /** @return array<int, string|Password> */
    public static function rules(): array
    {
        return ['string', Password::min(12)->mixedCase()->numbers()];
    }
}
