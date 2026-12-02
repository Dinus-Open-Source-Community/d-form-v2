<?php

namespace Tests\Unit\Form;

use App\Rules\FormDateRange;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FormDateRangeTest extends TestCase
{
    public function test_it_accepts_two_ordered_iso_dates(): void
    {
        $validator = $this->validator(['2026-04-01', '2026-04-30']);

        $this->assertTrue($validator->passes(), $validator->errors()->first());
    }

    public function test_it_accepts_a_range_with_the_same_start_and_end_date(): void
    {
        $validator = $this->validator(['2026-04-01', '2026-04-01']);

        $this->assertTrue($validator->passes(), $validator->errors()->first());
    }

    #[DataProvider('invalidRanges')]
    public function test_it_rejects_invalid_date_range_shapes_and_order(mixed $value): void
    {
        $validator = $this->validator($value);

        $this->assertFalse($validator->passes());
    }

    public static function invalidRanges(): array
    {
        return [
            'reversed dates' => [['2026-04-30', '2026-04-01']],
            'invalid start date' => [['2026-02-30', '2026-04-01']],
            'invalid end date' => [['2026-04-01', 'not-a-date']],
            'one endpoint' => [['2026-04-01']],
            'extra endpoint' => [['2026-04-01', '2026-04-02', '2026-04-03']],
            'associative endpoints' => [['start' => '2026-04-01', 'end' => '2026-04-02']],
            'non-array answer' => ['2026-04-01'],
        ];
    }

    /**
     * @param mixed $value
     */
    private function validator(mixed $value): \Illuminate\Validation\Validator
    {
        return Validator::make(
            ['period' => $value],
            ['period' => ['required', new FormDateRange()]],
        );
    }
}
