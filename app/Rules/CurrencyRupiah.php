<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Validates canonical non-negative rupiah integer input without exceeding PHP's integer range. */
final class CurrencyRupiah implements ValidationRule
{
    /**
     * The value must be an integer or an unformatted string of decimal digits.
     * Empty input is left to the field's required/nullable rules.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === '') {
            return;
        }

        if (!is_int($value) && !is_string($value)) {
            $fail('Nominal rupiah harus berupa bilangan bulat tanpa pemisah.');

            return;
        }

        $digits = (string) $value;
        if (preg_match('/\A[0-9]+\z/', $digits) !== 1) {
            $fail('Nominal rupiah harus berupa bilangan bulat tanpa pemisah.');

            return;
        }

        $normalized = ltrim($digits, '0');
        $normalized = $normalized === '' ? '0' : $normalized;
        $maximum = (string) PHP_INT_MAX;

        if (
            strlen($normalized) > strlen($maximum)
            || (strlen($normalized) === strlen($maximum) && strcmp($normalized, $maximum) > 0)
        ) {
            $fail('Nominal rupiah melebihi batas nilai integer yang didukung.');
        }
    }
}
