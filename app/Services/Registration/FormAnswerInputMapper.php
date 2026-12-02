<?php

namespace App\Services\Registration;

use App\Models\Form;
use App\Models\FormField;
use App\Support\FormFieldTypeMapping;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Maps validated submission input to the `form_answers.answers` payload. */
final class FormAnswerInputMapper
{
    public function __construct(private readonly FormAnswerFileStorage $fileStorage)
    {
    }

    /**
     * Return consent field names whose answer must be supplied by each team participant.
     *
     * @param  Collection<int, FormField>  $fields
     * @return list<string>
     */
    public static function consentFieldNames(Collection $fields): array
    {
        return $fields
            ->filter(static fn (FormField $field): bool => FormFieldTypeMapping::builderTypeFromMetadata($field->metadata) === 'consent')
            ->pluck('name')
            ->values()
            ->all();
    }

    /**
     *
     * @param  array<string, mixed>  $validated  output of `Validator::validated()`
     * @param  Collection<int, FormField>  $fields  ordered form fields
     * @param  int  $extraMemberSlots  bundle participant slots beyond the leader
     * @return array{leader: array<string, mixed>, members: list<array<string, mixed>>}
     *
     */
    public function map(array $validated, Collection $fields, Form $form, int $extraMemberSlots = 0): array
    {
        $leader = $this->mapLeaderAnswers($validated, $fields, $form);

        if ($extraMemberSlots < 1) {
            return ['leader' => $leader, 'members' => []];
        }

        $duplicatable = array_flip(BundleSubmissionRules::duplicatableFieldNames($fields));
        /** @var list<array<string, mixed>> $members */
        $members = array_fill(0, $extraMemberSlots, []);

        foreach ($fields as $field) {
            if (BundleSubmissionRules::fieldIsDisplayOnly($field)) {
                continue;
            }

            $name = $field->name;

            if (! isset($duplicatable[$name])) {
                foreach (array_keys($members) as $index) {
                    $members[$index][$name] = $name === 'du_course_uid'
                        ? $this->valueFor($validated, $field, $form, BundleSubmissionRules::slotInputName($name, $index))
                        : $leader[$name];
                }

                continue;
            }

            for ($index = 0; $index < $extraMemberSlots; $index++) {
                $members[$index][$name] = $this->valueFor(
                    $validated,
                    $field,
                    $form,
                    BundleSubmissionRules::slotInputName($name, $index),
                );
            }
        }

        return ['leader' => $leader, 'members' => $members];
    }

    /**
     *
     * Merge mapped answers for the given fields into an existing payload.
     * @param  array<string, mixed>  $validated
     * @param  Collection<int, FormField>  $fields
     * @param  array<string, mixed>  $existingAnswers
     * @return array<string, mixed>
     *
     */
    public function mergeAnswers(
        array $validated,
        Collection $fields,
        Form $form,
        array $existingAnswers,
        bool $preserveStoredFiles = false,
    ): array {
        foreach ($fields as $field) {
            $value = $this->valueFor($validated, $field, $form, $field->name);

            if ($preserveStoredFiles
                && $field->input_type === 'fileUpload'
                && ($value === null || ($this->isMultipleUpload($field) && $value === []))) {
                continue;
            }

            $existingAnswers[$field->name] = $value;
        }

        return $existingAnswers;
    }

    /**
     *
     * @param  array<string, mixed>  $validated
     * @param  Collection<int, FormField>  $fields
     * @return array<string, mixed>
     *
     */
    private function mapLeaderAnswers(array $validated, Collection $fields, Form $form): array
    {
        $answers = [];

        foreach ($fields as $field) {
            if (BundleSubmissionRules::fieldIsDisplayOnly($field)) {
                continue;
            }

            $answers[$field->name] = $this->valueFor($validated, $field, $form, $field->name);
        }

        return $answers;
    }

    /**
     *
     * Read one answer from validated input; dotted names resolve nested keys.
     *
     * @param  array<string, mixed>  $validated
     *
     */
    private function valueFor(array $validated, FormField $field, Form $form, string $inputName): mixed
    {
        if ($field->input_type === 'fileUpload') {
            $file = Arr::get($validated, $inputName);

            if ($this->isMultipleUpload($field)) {
                if (! is_array($file)) {
                    return [];
                }

                /** @var list<UploadedFile> $files */
                $files = array_values(array_filter($file, static fn (mixed $item): bool => $item instanceof UploadedFile));

                return $files === [] ? [] : $this->fileStorage->storeMany($files, $form);
            }

            return $file instanceof UploadedFile ? $this->fileStorage->store($file, $form) : null;
        }

        if ($this->isConsentField($field)) {
            return $this->consentAnswer(Arr::get($validated, $inputName), $field);
        }

        if ($this->isScaleField($field)) {
            return (int) Arr::get($validated, $inputName);
        }

        if ($this->isMatrixField($field)) {
            return $this->matrixAnswer(Arr::get($validated, $inputName), $field);
        }

        if ($this->isLocationPickerField($field)) {
            return $this->locationPickerAnswer(Arr::get($validated, $inputName), $field);
        }

        if ($field->input_type === 'checkbox') {
            return Arr::get($validated, $inputName, []);
        }

        if ($field->input_type === 'selectInput' && $this->isMultipleSelect($field)) {
            return Arr::get($validated, $inputName, []);
        }

        if ($this->isMultipleDateField($field)) {
            return Arr::get($validated, $inputName, []) ?? [];
        }

        if ($this->isCurrencyField($field)) {
            $value = Arr::get($validated, $inputName);

            return $value === null || $value === '' ? null : (int) $value;
        }

        return Arr::get($validated, $inputName);
    }

    private function isConsentField(FormField $field): bool
    {
        return $field->input_type === 'checkbox'
            && FormFieldTypeMapping::builderTypeFromMetadata($field->metadata) === 'consent';
    }

    private function isScaleField(FormField $field): bool
    {
        return $field->input_type === 'input'
            && FormFieldTypeMapping::builderTypeFromMetadata($field->metadata) === 'scale';
    }

    private function isMatrixField(FormField $field): bool
    {
        return $field->input_type === 'checkbox'
            && FormFieldTypeMapping::builderTypeFromMetadata($field->metadata) === 'matrix';
    }

    private function isLocationPickerField(FormField $field): bool
    {
        return $field->input_type === 'input'
            && FormFieldTypeMapping::builderTypeFromMetadata($field->metadata) === 'location_picker';
    }

    /**
     * Store validated browser coordinates as JSON numbers and normalize label whitespace.
     *
     * @return array{lat: float, lng: float, label: string}|null
     */
    private function locationPickerAnswer(mixed $value, FormField $field): ?array
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        if (
            ! is_array($value)
            || ! is_numeric($value['lat'] ?? null)
            || ! is_numeric($value['lng'] ?? null)
            || ! is_string($value['label'] ?? null)
        ) {
            throw ValidationException::withMessages([
                $field->name => 'The submitted location is invalid. Please reload the form and try again.',
            ]);
        }

        return [
            'lat' => (float) $value['lat'],
            'lng' => (float) $value['lng'],
            'label' => trim($value['label']),
        ];
    }

    /**
     * Reorder the submitted row map to match the row order stored in metadata.
     *
     * @return array<string, string>
     */
    private function matrixAnswer(mixed $value, FormField $field): array
    {
        if (! is_array($value)) {
            return [];
        }

        $metadata = $field->metadata instanceof Collection
            ? $field->metadata->all()
            : (is_array($field->metadata) ? $field->metadata : []);
        $rows = $metadata['rows'] ?? null;
        if (! is_array($rows) || ! array_is_list($rows)) {
            return [];
        }

        $orderedAnswers = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['id'] ?? null)) {
                continue;
            }

            $rowId = $row['id'];
            $columnId = $value[$rowId] ?? null;
            if (is_string($columnId)) {
                $orderedAnswers[$rowId] = $columnId;
            }
        }

        return $orderedAnswers;
    }

    /**
     * Create consent evidence using only the submitted checkbox state and the
     * policy version currently stored on the field.
     *
     * @return array{agreed: true, agreed_at: string, policyVersion: string}|null
     *
     * @throws ValidationException When persisted consent metadata is invalid.
     */
    private function consentAnswer(mixed $value, FormField $field): ?array
    {
        if (! filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        $metadata = $field->metadata;
        $policyVersion = $metadata instanceof Collection
            ? $metadata->get('policyVersion')
            : (is_array($metadata) ? ($metadata['policyVersion'] ?? null) : null);

        if (! is_string($policyVersion) || trim($policyVersion) === '') {
            throw ValidationException::withMessages([
                $field->name => 'The consent policy is unavailable. Please reload the form and try again.',
            ]);
        }

        return [
            'agreed' => true,
            'agreed_at' => CarbonImmutable::now('UTC')->toIso8601String(),
            'policyVersion' => $policyVersion,
        ];
    }

    private function isCurrencyField(FormField $field): bool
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

    private function isMultipleSelect(FormField $field): bool
    {
        $metadata = $field->metadata;

        $isMultiple = $metadata instanceof Collection
            ? $metadata->get('is_multiple')
            : (is_array($metadata) ? ($metadata['is_multiple'] ?? null) : null);

        return filter_var($isMultiple, FILTER_VALIDATE_BOOLEAN);
    }

    private function isMultipleDateField(FormField $field): bool
    {
        if ($field->input_type !== 'datePicker') {
            return false;
        }

        $metadata = $field->metadata;
        $isMultiple = $metadata instanceof Collection
            ? $metadata->get('multiple')
            : (is_array($metadata) ? ($metadata['multiple'] ?? null) : null);

        return filter_var($isMultiple, FILTER_VALIDATE_BOOLEAN);
    }

    private function isMultipleUpload(FormField $field): bool
    {
        $metadata = $field->metadata;
        $isMultiple = $metadata instanceof Collection
            ? ($metadata->get('multiple') ?? $metadata->get('is_multiple'))
            : (is_array($metadata) ? ($metadata['multiple'] ?? $metadata['is_multiple'] ?? null) : null);

        return filter_var($isMultiple, FILTER_VALIDATE_BOOLEAN);
    }
}
