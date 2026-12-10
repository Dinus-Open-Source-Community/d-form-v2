<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class () extends Migration {
    private const CHUNK_SIZE = 500;

    private const BACKFILL_MARKER = '_searchable_backfill_v1';

    /** Backfill static single-select dropdown metadata without changing submitted answers. */
    public function up(): void
    {
        DB::table('form_fields')
            ->where('input_type', 'selectInput')
            ->orderBy('id')
            ->chunkById(self::CHUNK_SIZE, function ($fields): void {
                $updates = [];

                foreach ($fields as $field) {
                    $metadata = json_decode((string) $field->metadata, true);
                    if (! is_array($metadata) || ! $this->isStaticSingleSelect($field->name, $metadata)) {
                        continue;
                    }

                    $wasSearchable = filter_var($metadata['searchable'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    if ($wasSearchable && $this->hasValidOptionChoices($metadata['optionChoices'] ?? null)) {
                        continue;
                    }

                    $optionChoices = $this->normalizeOptionChoices($metadata);
                    if ($optionChoices === []) {
                        continue;
                    }

                    $metadata['searchable'] = true;
                    $metadata['optionChoices'] = $optionChoices;

                    if (! $wasSearchable) {
                        $metadata[self::BACKFILL_MARKER] = true;
                    }

                    $row = (array) $field;
                    $row['metadata'] = json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                    $updates[] = $row;
                }

                if ($updates !== []) {
                    DB::table('form_fields')->upsert($updates, ['id'], ['metadata']);
                }
            });
    }

    /** Revert the searchable flag added by this migration while keeping the additive option IDs. */
    public function down(): void
    {
        DB::table('form_fields')
            ->where('input_type', 'selectInput')
            ->orderBy('id')
            ->chunkById(self::CHUNK_SIZE, function ($fields): void {
                $updates = [];

                foreach ($fields as $field) {
                    $metadata = json_decode((string) $field->metadata, true);
                    if (! is_array($metadata) || ($metadata[self::BACKFILL_MARKER] ?? false) !== true) {
                        continue;
                    }

                    unset($metadata[self::BACKFILL_MARKER]);
                    $metadata['searchable'] = false;

                    $row = (array) $field;
                    $row['metadata'] = json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                    $updates[] = $row;
                }

                if ($updates !== []) {
                    DB::table('form_fields')->upsert($updates, ['id'], ['metadata']);
                }
            });
    }

    /**
     * Exclude dynamic and multiple-choice selects, whose validation contract is different.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function isStaticSingleSelect(string $name, array $metadata): bool
    {
        $builderType = $metadata['builderType'] ?? $metadata['builder_type'] ?? null;
        $optionSource = $metadata['options_source'] ?? null;

        return $name !== 'du_course_uid'
            && (! is_string($builderType) || $builderType === '' || $builderType === 'dropdown')
            && ! filter_var($metadata['is_multiple'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && (! is_string($optionSource) || trim($optionSource) === '');
    }

    /**
     * Resolve legacy label lists and ensure each choice has a unique persistent ID.
     *
     * @param  array<string, mixed>  $metadata
     * @return list<array{id: string, type: string, label: string}>
     */
    private function normalizeOptionChoices(array $metadata): array
    {
        $rules = is_array($metadata['rules'] ?? null) ? $metadata['rules'] : [];
        $sources = [
            $metadata['optionChoices'] ?? $metadata['option_choices'] ?? null,
            $metadata['options'] ?? null,
            $rules['in'] ?? null,
        ];

        foreach ($sources as $source) {
            $items = $this->choiceItems($source);
            $choices = [];
            $usedIds = [];
            $hasInvalidItem = false;

            foreach ($items as $item) {
                $id = is_array($item) && (is_string($item['id'] ?? null) || is_int($item['id'] ?? null))
                    ? trim((string) $item['id'])
                    : '';
                $labelValue = is_array($item)
                    ? ($item['label'] ?? $item['value'] ?? $item['text'] ?? $item['name'] ?? null)
                    : $item;

                if (! is_string($labelValue) && ! is_int($labelValue) && ! is_float($labelValue)) {
                    $hasInvalidItem = true;
                    break;
                }

                $label = trim((string) $labelValue);
                if ($label === '') {
                    if (is_string($item)) {
                        continue;
                    }

                    $hasInvalidItem = true;
                    break;
                }

                if ($id === '' || isset($usedIds[$id])) {
                    do {
                        $id = (string) Str::uuid();
                    } while (isset($usedIds[$id]));
                }

                $usedIds[$id] = true;
                $choices[] = ['id' => $id, 'type' => 'text', 'label' => $label];
            }

            if ($choices !== [] && ! $hasInvalidItem) {
                return $choices;
            }
        }

        return [];
    }

    /**
     * @return bool
     */
    private function hasValidOptionChoices(mixed $source): bool
    {
        if (! is_array($source) || ! array_is_list($source) || $source === []) {
            return false;
        }

        $seenIds = [];
        foreach ($source as $choice) {
            if (
                ! is_array($choice)
                || ! is_string($choice['id'] ?? null)
                || trim($choice['id']) === ''
                || ! is_string($choice['label'] ?? null)
                || trim($choice['label']) === ''
                || isset($seenIds[trim($choice['id'])])
            ) {
                return false;
            }

            $seenIds[trim($choice['id'])] = true;
        }

        return true;
    }

    /**
     * @return list<mixed>
     */
    private function choiceItems(mixed $source): array
    {
        if (is_string($source)) {
            $trimmed = trim($source);
            if ($trimmed === '') {
                return [];
            }

            if (str_starts_with($trimmed, '[') || str_starts_with($trimmed, '{')) {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    $source = $decoded;
                }
            }

            if (is_string($source)) {
                return explode(',', $trimmed);
            }
        }

        return is_array($source) ? array_values($source) : [];
    }
};
