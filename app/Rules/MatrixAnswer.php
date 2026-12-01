<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class MatrixAnswer implements ValidationRule
{
    /**
     * @param  list<string>  $rowIds
     * @param  list<string>  $columnIds
     */
    public function __construct(
        private readonly array $rowIds,
        private readonly array $columnIds,
        private readonly bool $requiredPerRow,
        private readonly bool $required,
    ) {
    }

    /** Validate a row ID to column ID map against the current matrix definition. */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '' || $value === []) {
            if ($this->requiredPerRow) {
                $fail('Setiap baris matriks wajib dijawab.');
            } elseif ($this->required) {
                $fail('Minimal satu baris matriks wajib dijawab.');
            }

            return;
        }

        if (! is_array($value)) {
            $fail('Jawaban matriks harus berupa pasangan baris dan kolom.');

            return;
        }

        $answeredRowIds = [];
        foreach ($value as $rowId => $columnId) {
            if ((! is_string($rowId) && ! is_int($rowId)) || ! in_array((string) $rowId, $this->rowIds, true)) {
                $fail('Jawaban matriks berisi baris yang tidak dikenal.');

                return;
            }

            if (! is_string($columnId) || ! in_array($columnId, $this->columnIds, true)) {
                $fail('Jawaban matriks berisi kolom yang tidak dikenal.');

                return;
            }

            $answeredRowIds[] = (string) $rowId;
        }

        if ($this->requiredPerRow && array_diff($this->rowIds, $answeredRowIds) !== []) {
            $fail('Setiap baris matriks wajib dijawab.');
        } elseif ($this->required && $answeredRowIds === []) {
            $fail('Minimal satu baris matriks wajib dijawab.');
        }
    }
}
