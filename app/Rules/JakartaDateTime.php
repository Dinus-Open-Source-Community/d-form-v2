<?php

namespace App\Rules;

use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;

final class JakartaDateTime implements ValidationRule
{
    private const FORMATS = [
        'Y-m-d\TH:iP',
        'Y-m-d\TH:i:sP',
        'Y-m-d\TH:i:s.vP',
        'Y-m-d\TH:i:s.uP',
    ];

    /**
     * Parses a strict ISO date-time carrying the Jakarta UTC+07:00 offset.
     */
    public static function parse(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || strlen($value) > 32 || str_contains($value, "\0")) {
            return null;
        }

        foreach (self::FORMATS as $format) {
            $dateTime = DateTimeImmutable::createFromFormat('!'.$format, $value);
            $errors = DateTimeImmutable::getLastErrors();

            if (
                $dateTime === false
                || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
                || $dateTime->format($format) !== $value
                || $dateTime->format('P') !== '+07:00'
            ) {
                continue;
            }

            return $dateTime;
        }

        return null;
    }

    /**
     * Validates a complete date-time string with the required Jakarta offset.
     */
    public function validate(string $attribute, mixed $value, \Closure $fail): void
    {
        if (self::parse($value) === null) {
            $fail('Tanggal dan waktu harus menggunakan format ISO 8601 dengan offset +07:00.');
        }
    }
}
