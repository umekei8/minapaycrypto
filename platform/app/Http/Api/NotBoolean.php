<?php

namespace App\Http\Api;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Laravel's integer rule lets JSON true through as 1. Amounts and counts in API bodies must be
 * numbers, so a boolean is refused (numeric strings such as "1000" stay accepted).
 */
class NotBoolean implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_bool($value)) {
            $fail("{$attribute} は数値で指定してください。");
        }
    }
}
