<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class FormMultiDate implements ValidationRule
{
    public function __construct(
        private readonly ?string $minimumDate = null,
        private readonly ?string $maximumDate = null,
    ) {
    }

    /**
     * Validates that selected dates are unique, ascending, and within date bounds.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value) || ! array_is_list($value)) {
            $fail('Tanggal pilihan harus berupa daftar tanggal.');

            return;
        }

        $minimumDate = FormDateRange::parseDate($this->minimumDate);
        $maximumDate = FormDateRange::parseDate($this->maximumDate);

        if (
            ($this->minimumDate !== null && $minimumDate === null)
            || ($this->maximumDate !== null && $maximumDate === null)
        ) {
            $fail('Batas tanggal pilihan harus berformat YYYY-MM-DD.');

            return;
        }

        $previousDate = null;
        foreach ($value as $dateValue) {
            $date = FormDateRange::parseDate($dateValue);
            if ($date === null) {
                $fail('Setiap tanggal pilihan harus berformat YYYY-MM-DD.');

                return;
            }

            if ($previousDate !== null && $date <= $previousDate) {
                $fail('Tanggal pilihan harus unik dan berurutan dari yang paling awal.');

                return;
            }

            if ($minimumDate !== null && $date < $minimumDate) {
                $fail('Tanggal pilihan berada di luar batas minimum yang diizinkan.');

                return;
            }

            if ($maximumDate !== null && $date > $maximumDate) {
                $fail('Tanggal pilihan berada di luar batas maksimum yang diizinkan.');

                return;
            }

            $previousDate = $date;
        }
    }
}
