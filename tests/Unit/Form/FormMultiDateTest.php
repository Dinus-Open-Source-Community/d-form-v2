<?php

namespace Tests\Unit\Form;

use App\Rules\FormMultiDate;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FormMultiDateTest extends TestCase
{
    public function test_it_accepts_unique_sorted_dates_with_inclusive_bounds(): void
    {
        $validator = $this->validator(
            ['2026-04-10', '2026-04-20'],
            '2026-04-10',
            '2026-04-20',
        );

        $this->assertTrue($validator->passes(), $validator->errors()->first());
    }

    #[DataProvider('invalidSelections')]
    public function test_it_rejects_invalid_date_selections(mixed $value): void
    {
        $validator = $this->validator($value);

        $this->assertFalse($validator->passes());
    }

    public static function invalidSelections(): array
    {
        return [
            'duplicate dates' => [['2026-04-01', '2026-04-01']],
            'unsorted dates' => [['2026-04-02', '2026-04-01']],
            'invalid calendar date' => [['2026-02-30']],
            'associative list' => [['first' => '2026-04-01']],
            'scalar value' => ['2026-04-01'],
        ];
    }

    public function test_it_rejects_dates_outside_configured_calendar_bounds(): void
    {
        $beforeMinimum = $this->validator(
            ['2026-03-31', '2026-04-01'],
            '2026-04-01',
        );
        $afterMaximum = $this->validator(
            ['2026-04-01', '2026-04-02'],
            null,
            '2026-04-01',
        );

        $this->assertFalse($beforeMinimum->passes());
        $this->assertFalse($afterMaximum->passes());
    }

    private function validator(
        mixed $value,
        ?string $minimumDate = null,
        ?string $maximumDate = null,
    ): \Illuminate\Validation\Validator {
        return Validator::make(
            ['dates' => $value],
            ['dates' => ['required', new FormMultiDate($minimumDate, $maximumDate)]],
        );
    }
}
