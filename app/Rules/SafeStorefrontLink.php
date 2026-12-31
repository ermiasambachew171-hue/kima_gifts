<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafeStorefrontLink implements ValidationRule
{
    public function __construct(private readonly bool $allowRelative = true) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value) || preg_match('/[\r\n\0]/', $value)) {
            $fail('Enter a valid HTTP(S) link or a root-relative path.');

            return;
        }

        $value = trim($value);

        if ($this->allowRelative && preg_match('#^/(?!/)#', $value)) {
            return;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true) || ! filter_var($value, FILTER_VALIDATE_URL)) {
            $fail('Enter a valid HTTP(S) link'.($this->allowRelative ? ' or a root-relative path.' : '.'));
        }
    }
}
