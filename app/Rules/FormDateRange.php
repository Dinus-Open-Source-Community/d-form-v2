<?php

namespace App\Rules;

use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;

final class FormDateRange implements ValidationRule
{
    public function __construct(
        private readonly ?string $minimumStartDate = null,
        private readonly ?string $maximumEndDate = null,
    ) {
    }

    /**
     * Validates an ordered pair of calendar dates and the configured endpoint bounds.
     */
    public function validate(string $attribute, mixed $value, \Closure $fail): void
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) !== 2) {
            $fail('Tanggal mulai dan selesai harus dipilih bersama.');

            return;
        }

        $startDate = self::parseDate($value[0]);
        $endDate = self::parseDate($value[1]);

        if ($startDate === null || $endDate === null) {
            $fail('Tanggal mulai dan selesai harus berformat YYYY-MM-DD.');

            return;
        }

        if ($endDate < $startDate) {
            $fail('Tanggal selesai tidak boleh sebelum tanggal mulai.');

            return;
        }

        $minimumStartDate = self::parseDate($this->minimumStartDate);
        if ($this->minimumStartDate !== null && ($minimumStartDate === null || $startDate < $minimumStartDate)) {
            $fail('Tanggal mulai berada di luar batas minimum yang diizinkan.');

            return;
        }

        $maximumEndDate = self::parseDate($this->maximumEndDate);
        if ($this->maximumEndDate !== null && ($maximumEndDate === null || $endDate > $maximumEndDate)) {
            $fail('Tanggal selesai berada di luar batas maksimum yang diizinkan.');
        }
    }

    /**
     * Parses a strict `Y-m-d` calendar date.
     */
    public static function parseDate(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || strlen($value) !== 10 || str_contains($value, "\0")) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            return null;
        }

        return $date;
    }
}
