<?php

namespace App\Support;

use App\Models\FormField;
use Illuminate\Support\Collection;

/** Keeps currency answers exact when they cross the PHP-to-JavaScript display boundary. */
final class FormCurrencyAnswer
{
    /**
     * @param  Collection<int, FormField>  $fields
     * @return list<string>
     */
    public static function fieldNames(Collection $fields): array
    {
        return $fields
            ->filter(self::isCurrencyField(...))
            ->pluck('name')
            ->values()
            ->all();
    }

    public static function isCurrencyField(FormField $field): bool
    {
        if ($field->input_type !== 'input') {
            return false;
        }

        $metadata = $field->metadata;
        $rules = $metadata instanceof Collection
            ? $metadata->get('rules')
            : (is_array($metadata) ? ($metadata['rules'] ?? null) : null);

        $format = $rules instanceof Collection
            ? $rules->get('format')
            : (is_array($rules) ? ($rules['format'] ?? null) : null);

        return $format === 'currency';
    }

    /**
     * @param  array<string, mixed>  $answers
     * @param  list<string>  $currencyFieldNames
     * @return array<string, mixed>
     */
    public static function preservePrecisionForDisplay(array $answers, array $currencyFieldNames): array
    {
        foreach ($currencyFieldNames as $fieldName) {
            if (array_key_exists($fieldName, $answers) && is_int($answers[$fieldName])) {
                $answers[$fieldName] = (string) $answers[$fieldName];
            }
        }

        return $answers;
    }
}
