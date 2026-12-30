<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidPhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $phone = is_string($value) ? trim($value) : '';
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (! preg_match('/^\+?[0-9\s().-]+$/', $phone)
            || strlen($digits) < 9
            || strlen($digits) > 15) {
            $fail('Enter a valid international phone number with 9 to 15 digits.');
        }
    }
}
