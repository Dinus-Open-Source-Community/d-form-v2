<?php

namespace Tests\Unit\Form;

use App\Rules\JakartaDateTime;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class JakartaDateTimeTest extends TestCase
{
    #[DataProvider('validValues')]
    public function test_it_accepts_iso_datetime_values_with_jakarta_offset(string $value): void
    {
        $validator = Validator::make(
            ['value' => $value],
            ['value' => [new JakartaDateTime()]],
        );

        $this->assertTrue($validator->passes(), $validator->errors()->first());
    }

    public static function validValues(): array
    {
        return [
            'minute precision' => ['2026-11-29T18:40+07:00'],
            'second precision' => ['2026-11-29T18:40:00+07:00'],
            'millisecond precision' => ['2026-11-29T18:40:00.123+07:00'],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_it_rejects_invalid_or_non_jakarta_datetime_values(string $value): void
    {
        $validator = Validator::make(
            ['value' => $value],
            ['value' => [new JakartaDateTime()]],
        );

        $this->assertFalse($validator->passes());
    }

    public static function invalidValues(): array
    {
        return [
            'date only' => ['2026-11-29'],
            'time only' => ['18:40:00+07:00'],
            'no offset' => ['2026-11-29T18:40:00'],
            'utc offset' => ['2026-11-29T11:40:00Z'],
            'different offset' => ['2026-11-29T18:40:00+08:00'],
            'invalid day' => ['2026-02-30T18:40:00+07:00'],
        ];
    }
}
