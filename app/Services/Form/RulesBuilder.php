<?php

namespace App\Services\Form;

use App\Models\FormField;
use App\Models\FormSession;
use App\Rules\FormDateRange;
use App\Rules\LocationPickerAnswer;
use App\Rules\MatrixAnswer;
use App\Rules\FormMultiDate;
use App\Rules\JakartaDateTime;
use App\Rules\SafeUploadFile;
use App\Support\FieldInputPatterns;
use App\Support\FormFieldTypeMapping;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class RulesBuilder
{
    private const BIRTH_DATE_TIMEZONE = 'Asia/Jakarta';

    public const DISPLAY_ONLY_BUILDER_TYPES = FormFieldTypeMapping::DISPLAY_ONLY_BUILDER_TYPES;

    public const DIRECT_MAP = [
        'min'      => 'min',
        'max'      => 'max',
        'mimes'    => 'mimes',
        'max_size' => 'max',             // Laravel pakai 'max' untuk size file (KB)
        'min_date' => 'after_or_equal',
        'max_date' => 'before_or_equal',
    ];

    /** Field whose validated key must never reach `form_answers.answers`. */
    public static function isDisplayOnlyField(FormField $field): bool
    {
        $builderType = FormFieldTypeMapping::builderTypeFromMetadata($field->metadata);
        if (FormFieldTypeMapping::isDisplayOnlyBuilderType($builderType)) {
            return true;
        }

        // Legacy rows may still carry the (now rejected) `banner` input type.
        return $field->input_type === 'banner';
    }

    /**
     *
     * Method ini untuk mengambil rules dari field-field untuk dibuild nantinya
     * @template T of \App\Models\FormField
     * @param Collection<int, T> $fields
     *
     *
     */
    public static function extractRulesFromFields(Collection $fields, ?string $formId = null): array
    {
        $result = [];

        foreach ($fields as $field) {
            if (self::isDisplayOnlyField($field)) {
                continue;
            }

            $metadata = self::metadataArray($field);
            $ruleSet = $metadata['rules'] ?? [];
            $inputSubtype = $metadata['type'] ?? null;
            $options = $metadata['options'] ?? null;
            $builderType = FormFieldTypeMapping::builderTypeFromMetadata($metadata);

            if (!is_array($ruleSet)) {
                $ruleSet = [];
            }

            // Internal key: pola ketat mengikuti `metadata.type`, bukan input klien.
            unset($ruleSet['input_subtype']);

            if ($field->input_type === 'input' && $builderType !== 'scale' && is_string($inputSubtype)) {
                $ruleSet['input_subtype'] = $inputSubtype;
            }

            // Format pilihan admin menang atas tipe field, supaya field lama bertipe teks
            // tetap bisa divalidasi sebagai angka, WhatsApp, email, NIK, NIM, atau kode pos.
            $explicitFormat = $ruleSet['format'] ?? null;

            if ($field->input_type === 'input' && $builderType !== 'scale' && is_string($explicitFormat) && $explicitFormat !== '') {
                $ruleSet['input_subtype'] = $explicitFormat;
            }

            if ($field->input_type === 'input' && $builderType === 'scale') {
                $ruleSet['is_scale'] = true;
                $minimum = filter_var($metadata['scaleMin'] ?? null, FILTER_VALIDATE_INT);
                $maximum = filter_var($metadata['scaleMax'] ?? null, FILTER_VALIDATE_INT);

                if ($minimum !== false) {
                    $ruleSet['scale_min'] = $minimum;
                }

                if ($maximum !== false) {
                    $ruleSet['scale_max'] = $maximum;
                }
            }

            if ($field->input_type === 'input' && $builderType === 'location_picker') {
                $ruleSet['location_picker'] = true;
                $ruleSet['location_center'] = $metadata['center'] ?? null;
                $ruleSet['location_radius_meters'] = $metadata['radiusMeters'] ?? null;
                $ruleSet['location_radius_configured'] = array_key_exists('radiusMeters', $metadata)
                    && $metadata['radiusMeters'] !== null
                    && $metadata['radiusMeters'] !== '';
            }

            if ($field->input_type === 'input' && $builderType === 'url') {
                $ruleSet['url'] = true;
            }

            if ($field->input_type === 'radio' && $builderType === 'choice_cards') {
                $ruleSet['choice_cards'] = true;
                $ruleSet['allowed_choice_ids'] = self::choiceCardOptionIds($options);
                $ruleSet['scalar_guard'] = 'string';
            } elseif ($field->input_type === 'radio' && is_string($options) && $options !== '') {
                $ruleSet['in'] = $options;
            }

            if ($field->input_type === 'selectInput' && $builderType === 'slot_picker') {
                $ruleSet['slot_picker'] = true;
                $ruleSet['allowed_session_ids'] = FormSession::query()
                    ->where('form_id', $formId ?? $field->form_id)
                    ->pluck('id')
                    ->all();
                $ruleSet['scalar_guard'] = 'string';
            }

            // Canonical option sources: builder writes rules.in + optionChoices,
            // older forms only have metadata.options.
            $choices = self::resolveChoices($metadata, $ruleSet);

            if ($field->input_type === 'checkbox' && $builderType === 'matrix') {
                $ruleSet['matrix'] = true;
                $ruleSet['matrix_rows'] = $metadata['rows'] ?? [];
                $ruleSet['matrix_columns'] = $metadata['columns'] ?? [];
                $ruleSet['matrix_required_per_row'] = filter_var(
                    $metadata['requiredPerRow'] ?? false,
                    FILTER_VALIDATE_BOOLEAN,
                );
            } elseif ($field->input_type === 'checkbox' && $builderType === 'consent') {
                $ruleSet['consent'] = true;
            } elseif ($field->input_type === 'checkbox') {
                $ruleSet['is_checkbox'] = true;
                if ($choices !== []) {
                    $ruleSet['allowed_choices'] = $choices;
                }
            }

            if ($field->input_type === 'selectInput') {
                $isMultiple = filter_var($metadata['is_multiple'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $isSearchable = filter_var($metadata['searchable'] ?? false, FILTER_VALIDATE_BOOLEAN);

                if ($isMultiple) {
                    $ruleSet['is_multiple'] = true;
                    if ($choices !== []) {
                        $ruleSet['allowed_choices'] = $choices;
                    }
                }

                if ($isSearchable) {
                    $ruleSet['searchable_dropdown'] = true;
                    $ruleSet['allowed_choice_ids'] = self::searchableOptionIds($metadata['optionChoices'] ?? null);
                    $ruleSet['scalar_guard'] = 'string';
                }
            }

            if (
                in_array($field->input_type, ['selectInput', 'radio'], true)
                && self::choicesAreNumeric($choices)
                && empty($ruleSet['searchable_dropdown'])
                && empty($ruleSet['choice_cards'])
            ) {
                $ruleSet['scalar_guard'] = 'numeric';
            }

            if ($field->input_type === 'datePicker') {
                $ruleSet['scalar_guard'] = 'date';

                if (filter_var($metadata['multiple'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $ruleSet['multiple_dates'] = true;
                } elseif (filter_var($metadata['range'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $ruleSet['date_range'] = true;
                } elseif (filter_var($metadata['withTime'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $ruleSet['datetime_with_offset'] = true;
                }

                if (($metadata['validationPreset'] ?? null) === 'birth_date') {
                    $ruleSet['birth_date'] = true;
                    foreach (['minAge' => 'birth_date_min_age', 'maxAge' => 'birth_date_max_age'] as $key => $ruleKey) {
                        $age = filter_var(
                            $metadata[$key] ?? null,
                            FILTER_VALIDATE_INT,
                            ['options' => ['min_range' => 0]],
                        );
                        if ($age !== false) {
                            $ruleSet[$ruleKey] = $age;
                        }
                    }
                }
            }

            if ($field->input_type === 'input' && $builderType !== 'scale' && $inputSubtype === 'number') {
                $ruleSet['scalar_guard'] = 'numeric';
            }

            if ($field->input_type === 'fileUpload') {
                $ruleSet['is_file'] = true;
                if (array_key_exists('allowed_mime_types', $metadata)) {
                    $ruleSet['allowed_mime_types'] = $metadata['allowed_mime_types'];
                } elseif (is_string($builderType)) {
                    $defaultMimes = self::defaultUploadMimeTypes($builderType);
                    if ($defaultMimes !== []) {
                        $ruleSet['allowed_mime_types'] = $defaultMimes;
                    }
                }
                $isMultipleUpload = filter_var(
                    $metadata['multiple'] ?? $metadata['is_multiple'] ?? false,
                    FILTER_VALIDATE_BOOLEAN,
                );
                if ($isMultipleUpload) {
                    $ruleSet['is_multiple_file'] = true;
                    if (array_key_exists('max_files', $metadata)) {
                        $ruleSet['max_files'] = $metadata['max_files'];
                    }
                    if (array_key_exists('max_total_size_kb', $metadata)) {
                        $ruleSet['max_total_size_kb'] = $metadata['max_total_size_kb'];
                    }
                }
            }

            $result[(string) $field->name] = $ruleSet;
        }

        return $result;
    }

    /**
     *
     * Mengonversi custom rules array menjadi Laravel Validation rules.
     *
     * @param array<string, array<string, mixed>> $customRules
     * @param bool $requireScalarString Tambahkan guard tipe skalar untuk field
     * agar payload array/objek tidak lolos `required` lalu tersimpan
     * sebagai array. Guard mengikuti tipe field (`string`, `numeric`
     * untuk select/number numerik, `date` untuk datePicker). Default aman
     * untuk jawaban user; `false` hanya untuk caller yang memang butuh
     * rules mentah (mis. payload non-jawaban).
     * @return array<string, array<int, string|Closure|FormDateRange|FormMultiDate|JakartaDateTime|LocationPickerAnswer|SafeUploadFile|\Illuminate\Validation\Rules\In>>
     *
     */
    public static function build(array $customRules, bool $requireScalarString = true): array
    {
        $laravelRules = [];

        foreach ($customRules as $fieldName => $rules) {
            $mappedRules = [];

            $isRequired   = filter_var($rules['required'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $isCheckbox   = !empty($rules['is_checkbox']);
            $isConsent    = !empty($rules['consent']);
            $isScale      = !empty($rules['is_scale']);
            $isLocationPicker = !empty($rules['location_picker']);
            $isMatrix     = !empty($rules['matrix']);
            $isChoiceCards = !empty($rules['choice_cards']);
            $isSlotPicker = !empty($rules['slot_picker']);
            $isMultiple   = !empty($rules['is_multiple']);
            $isMultipleFile = !empty($rules['is_multiple_file']);

            if ($isMatrix) {
                $matrixRules = [];
                if ($isRequired || filter_var($rules['matrix_required_per_row'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $matrixRules[] = 'required';
                }

                $matrixRules[] = new MatrixAnswer(
                    self::matrixChoiceIds($rules['matrix_rows'] ?? null),
                    self::matrixChoiceIds($rules['matrix_columns'] ?? null),
                    filter_var($rules['matrix_required_per_row'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    $isRequired,
                );
                $laravelRules[$fieldName] = $matrixRules;
                continue;
            }

            if ($isSlotPicker) {
                $mappedRules = [$isRequired ? 'required' : 'nullable'];
                if ($requireScalarString) {
                    $mappedRules[] = 'string';
                }

                $sessionIds = is_array($rules['allowed_session_ids'] ?? null)
                    ? $rules['allowed_session_ids']
                    : [];
                $mappedRules[] = Rule::in($sessionIds);
                $laravelRules[$fieldName] = $mappedRules;
                continue;
            }

            if ($isChoiceCards) {
                $mappedRules = [$isRequired ? 'required' : 'nullable'];
                if ($requireScalarString) {
                    $mappedRules[] = 'string';
                }
                $optionIds = is_array($rules['allowed_choice_ids'] ?? null)
                    ? $rules['allowed_choice_ids']
                    : [];
                $mappedRules[] = Rule::in($optionIds);
                $laravelRules[$fieldName] = $mappedRules;
                continue;
            }

            if ($isConsent) {
                $laravelRules[$fieldName] = $isRequired
                    ? ['required', 'accepted']
                    : ['nullable', 'boolean'];
                continue;
            }

            if ($isScale) {
                $mappedRules = ['required', 'integer'];

                if (is_int($rules['scale_min'] ?? null)) {
                    $mappedRules[] = 'min:'.$rules['scale_min'];
                }

                if (is_int($rules['scale_max'] ?? null)) {
                    $mappedRules[] = 'max:'.$rules['scale_max'];
                }

                $laravelRules[$fieldName] = $mappedRules;
                continue;
            }

            if ($isLocationPicker) {
                $center = is_array($rules['location_center'] ?? null)
                    ? $rules['location_center']
                    : null;
                $radiusMeters = is_numeric($rules['location_radius_meters'] ?? null)
                    ? (float) $rules['location_radius_meters']
                    : null;

                $laravelRules[$fieldName] = [
                    $isRequired ? 'required' : 'nullable',
                    new LocationPickerAnswer([
                        'center' => $center,
                        'radius_meters' => $radiusMeters,
                        'radius_configured' => (bool) ($rules['location_radius_configured'] ?? false),
                    ]),
                ];
                continue;
            }

            if ($isCheckbox) {
                $mappedRules[] = $isRequired ? 'required' : 'nullable';
                $mappedRules[] = 'array';
                $laravelRules["{$fieldName}.*"] = self::elementRules($rules);
                $laravelRules[$fieldName] = $mappedRules;
                continue;
            }

            if (! empty($rules['multiple_dates'])) {
                $minimumCount = is_numeric($rules['min'] ?? null) ? (int) $rules['min'] : null;
                $maximumCount = is_numeric($rules['max'] ?? null) ? (int) $rules['max'] : null;
                $mappedRules[] = $isRequired || ($minimumCount !== null && $minimumCount > 0)
                    ? 'required'
                    : 'nullable';
                $mappedRules[] = 'array';

                if ($minimumCount !== null) {
                    $mappedRules[] = "min:{$minimumCount}";
                }

                if ($maximumCount !== null) {
                    $mappedRules[] = "max:{$maximumCount}";
                }

                $mappedRules[] = new FormMultiDate(
                    is_string($rules['min_date'] ?? null) ? $rules['min_date'] : null,
                    is_string($rules['max_date'] ?? null) ? $rules['max_date'] : null,
                );
                $laravelRules[$fieldName] = $mappedRules;

                continue;
            }

            if ($isMultiple) {
                $mappedRules[] = $isRequired ? 'required' : 'nullable';
                $mappedRules[] = 'array';
                $laravelRules["{$fieldName}.*"] = self::elementRules($rules);
                $laravelRules[$fieldName] = $mappedRules;
                continue;
            }

            $isFile = ! empty($rules['is_file']);

            if ($isFile) {
                $mappedRules = self::fileRules($rules, $isRequired, $isMultipleFile);
                $laravelRules[$fieldName] = $mappedRules;
                if ($isMultipleFile) {
                    $laravelRules["{$fieldName}.*"] = self::fileElementRules($rules);
                }
                continue;
            }

            if (! empty($rules['searchable_dropdown'])) {
                $mappedRules[] = $isRequired ? 'required' : 'nullable';
                if ($requireScalarString) {
                    $mappedRules[] = 'string';
                }
                $optionIds = is_array($rules['allowed_choice_ids'] ?? null)
                    ? $rules['allowed_choice_ids']
                    : [];
                $mappedRules[] = Rule::in($optionIds);
                $laravelRules[$fieldName] = $mappedRules;

                continue;
            }

            if (! empty($rules['date_range'])) {
                $mappedRules = [
                    $isRequired ? 'required' : 'nullable',
                    new FormDateRange(
                        is_string($rules['min_date'] ?? null) ? $rules['min_date'] : null,
                        is_string($rules['max_date'] ?? null) ? $rules['max_date'] : null,
                    ),
                ];
                $laravelRules[$fieldName] = $mappedRules;

                continue;
            }

            if ($isRequired) {
                $mappedRules[] = 'required';
            } else {
                $mappedRules[] = 'nullable';
            }

            if ($requireScalarString) {
                $mappedRules[] = self::scalarGuardRule($rules);
            }

            if (!empty($rules['birth_date'])) {
                $mappedRules[] = 'date_format:Y-m-d';
                $mappedRules[] = self::birthDateRule($rules);
            }

            if (! empty($rules['datetime_with_offset'])) {
                $mappedRules[] = new JakartaDateTime();
            }

            foreach (self::DIRECT_MAP as $customKey => $laravelKey) {
                $val = $rules[$customKey] ?? '';
                if ($val !== '') {
                    $mappedRules[] = "{$laravelKey}:{$val}";
                }
            }

            if (!empty($rules['input_subtype']) && is_string($rules['input_subtype'])) {
                foreach (FieldInputPatterns::rulesFor($rules['input_subtype']) as $subtypeRule) {
                    $mappedRules[] = $subtypeRule;
                }
            }

            if (!empty($rules['url'])) {
                $mappedRules[] = 'url';
            }

            if (!empty($rules['regex'])) {
                $pattern = trim((string) $rules['regex'], '/');
                $mappedRules[] = 'regex:/'.str_replace('/', '\/', $pattern).'/';
            }

            if (!empty($rules['in'])) {
                $allowedValues = self::normalizeChoiceList($rules['in']);
                if ($allowedValues !== []) {
                    $mappedRules[] = Rule::in($allowedValues);
                }
            }

            $laravelRules[$fieldName] = $mappedRules;
        }

        return $laravelRules;
    }

    /**
     *
     * @param array<string, mixed> $rules
     * @return array<int, string|Closure>
     *
     */
    private static function fileRules(array $rules, bool $required, bool $multiple): array
    {
        $mappedRules = [$required ? 'required' : 'nullable'];

        if (! $multiple) {
            $mappedRules[] = 'file';

            return array_merge($mappedRules, [self::safeUploadRule($rules)]);
        }

        $mappedRules[] = 'array';
        $mappedRules[] = 'max:'.self::boundedMaxFiles($rules['max_files'] ?? null);
        $mappedRules[] = self::totalSizeRule(self::boundedMaxTotalSizeKb($rules['max_total_size_kb'] ?? null));

        return $mappedRules;
    }

    /**
     *
     * @param array<string, mixed> $rules
     * @return array<int, string|SafeUploadFile>
     *
     */
    private static function fileElementRules(array $rules): array
    {
        return ['file', self::safeUploadRule($rules)];
    }

    /** @param array<string, mixed> $rules */
    private static function safeUploadRule(array $rules): SafeUploadFile
    {
        $extensions = self::extensionsFromRules($rules);

        return new SafeUploadFile(
            $extensions !== [] ? $extensions : SafeUploadFile::DEFAULT_FORMATS,
            is_numeric($rules['max_size'] ?? null) ? (int) $rules['max_size'] : null,
        );
    }

    /** @param array<string, mixed> $rules @return list<string> */
    private static function extensionsFromRules(array $rules): array
    {
        $mimeTypes = self::normalizeMimeTypes($rules['allowed_mime_types'] ?? null);
        $extensions = [];
        foreach ($mimeTypes as $mimeType) {
            $extensions = array_merge($extensions, match ($mimeType) {
                'image/jpeg' => ['jpg', 'jpeg'],
                'image/png' => ['png'],
                'image/webp' => ['webp'],
                'image/gif' => ['gif'],
                'application/pdf' => ['pdf'],
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
                'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['pptx'],
                'text/csv' => ['csv'],
                'text/plain' => ['txt'],
                default => [],
            });
        }
        if ($extensions !== []) {
            return array_values(array_unique($extensions));
        }

        $mimesVal = $rules['mimes'] ?? config('events.forms.upload_allowed_mimes', 'pdf,jpg,jpeg,png,webp,gif');
        if (! is_string($mimesVal) || trim($mimesVal) === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (string $extension): string => strtolower(trim($extension)),
            explode(',', str_replace(' ', '', $mimesVal)),
        )));
    }

    /** @return list<string> */
    private static function normalizeMimeTypes(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, static fn (mixed $mime): bool => is_string($mime) && trim($mime) !== ''));
    }

    /** @return list<string> */
    private static function defaultUploadMimeTypes(string $builderType): array
    {
        return match ($builderType) {
            'image_upload' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
            'file_upload' => [
                'application/pdf',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'text/csv',
                'text/plain',
            ],
            default => [],
        };
    }

    private static function boundedMaxFiles(mixed $value): int
    {
        $maximum = max(1, min(5, (int) config('events.forms.upload_max_files', 5)));
        $configured = is_numeric($value) ? (int) $value : $maximum;

        return max(1, min($maximum, $configured));
    }

    private static function boundedMaxTotalSizeKb(mixed $value): int
    {
        $maximum = max(1, min(20 * 1024, (int) config('events.forms.upload_max_total_size_kb', 20 * 1024)));
        $configured = is_numeric($value) ? (int) $value : $maximum;

        return max(1, min($maximum, $configured));
    }

    private static function totalSizeRule(int $maxTotalSizeKb): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($maxTotalSizeKb): void {
            if (! is_array($value)) {
                return;
            }

            $totalBytes = 0;
            foreach ($value as $file) {
                if ($file instanceof UploadedFile) {
                    $totalBytes += (int) ($file->getSize() ?? 0);
                }
            }

            if ($totalBytes > $maxTotalSizeKb * 1024) {
                $fail('The total uploaded files may not be greater than '.self::formatSizeLimit($maxTotalSizeKb).'.');
            }
        };
    }

    /**
     * Validates a birth date and computes age using the Jakarta calendar date.
     *
     * @param array<string, mixed> $rules
     */
    private static function birthDateRule(array $rules): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($rules): void {
            if (!is_string($value)) {
                return;
            }

            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, self::BIRTH_DATE_TIMEZONE);
            if ($date === false || $date->format('Y-m-d') !== $value) {
                return;
            }

            $today = CarbonImmutable::now(self::BIRTH_DATE_TIMEZONE)->startOfDay();
            if ($date->greaterThan($today)) {
                $fail('Tanggal lahir tidak boleh berada di masa depan.');

                return;
            }

            $age = $date->diff($today)->y;
            $minimumAge = $rules['birth_date_min_age'] ?? null;
            if (is_int($minimumAge) && $age < $minimumAge) {
                $fail("Umur minimal untuk tanggal lahir ini adalah {$minimumAge} tahun.");
            }

            $maximumAge = $rules['birth_date_max_age'] ?? null;
            if (is_int($maximumAge) && $age > $maximumAge) {
                $fail("Umur maksimal untuk tanggal lahir ini adalah {$maximumAge} tahun.");
            }
        };
    }

    private static function formatSizeLimit(int $kilobytes): string
    {
        return intdiv($kilobytes, 1024).' MB';
    }

    /**
     *
     * @return array<string, mixed>
     *
     */
    private static function metadataArray(FormField $field): array
    {
        $metadata = $field->metadata;

        if ($metadata instanceof Collection) {
            return $metadata->all();
        }

        if (is_object($metadata) && method_exists($metadata, 'toArray')) {
            return $metadata->toArray();
        }

        return is_array($metadata) ? $metadata : [];
    }

    /**
     *
     * Rules for one element of an array-valued field (`checkbox`, multi-select).
     * @param  array<string, mixed>  $rules
     * @return array<int, string|\Illuminate\Validation\Rules\In>
     *
     */
    private static function elementRules(array $rules): array
    {
        $allowedValues = self::normalizeChoiceList($rules['allowed_choices'] ?? null);

        return $allowedValues === [] ? ['string'] : ['string', Rule::in($allowedValues)];
    }

    /**
     *
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $ruleSet
     * @return list<string>
     *
     */
    private static function resolveChoices(array $metadata, array $ruleSet): array
    {
        $choices = self::normalizeChoiceList($ruleSet['in'] ?? null);
        if ($choices === []) {
            $choices = self::normalizeChoiceList($metadata['optionChoices'] ?? null);
        }
        if ($choices === []) {
            $choices = self::normalizeChoiceList($metadata['options'] ?? null);
        }

        return $choices;
    }

    /**
     * Extracts stable option identifiers from a static searchable dropdown list.
     *
     * @return list<string>
     */
    private static function searchableOptionIds(mixed $optionChoices): array
    {
        if (! is_array($optionChoices) || ! array_is_list($optionChoices)) {
            return [];
        }

        $optionIds = [];
        foreach ($optionChoices as $choice) {
            if (! is_array($choice) || ! is_string($choice['id'] ?? null)) {
                continue;
            }

            $optionId = trim($choice['id']);
            if ($optionId !== '' && ! in_array($optionId, $optionIds, true)) {
                $optionIds[] = $optionId;
            }
        }

        return $optionIds;
    }

    /**
     * @return list<string>
     */
    private static function choiceCardOptionIds(mixed $options): array
    {
        if (! is_array($options) || ! array_is_list($options)) {
            return [];
        }

        $optionIds = [];
        foreach ($options as $option) {
            if (! is_array($option) || ! is_string($option['id'] ?? null)) {
                continue;
            }

            $optionId = trim($option['id']);
            if ($optionId !== '' && ! in_array($optionId, $optionIds, true)) {
                $optionIds[] = $optionId;
            }
        }

        return $optionIds;
    }

    /**
     * Extract stable IDs from matrix row or column definitions.
     *
     * @return list<string>
     */
    private static function matrixChoiceIds(mixed $choices): array
    {
        if (! is_array($choices) || ! array_is_list($choices)) {
            return [];
        }

        $ids = [];
        foreach ($choices as $choice) {
            if (is_array($choice) && is_string($choice['id'] ?? null) && trim($choice['id']) !== '') {
                $ids[] = $choice['id'];
            }
        }

        return $ids;
    }

    /**
     *
     * @param  list<string>  $choices
     *
     */
    private static function choicesAreNumeric(array $choices): bool
    {
        if ($choices === []) {
            return false;
        }

        foreach ($choices as $choice) {
            if (!is_numeric($choice)) {
                return false;
            }
        }

        return true;
    }

    /**
     *
     * Scalar guard for a field: rejects array/object payloads while keeping the
     * field's natural scalar type (numeric select/number, date).
     *
     * @param  array<string, mixed>  $rules
     *
     */
    private static function scalarGuardRule(array $rules): string
    {
        $guard = $rules['scalar_guard'] ?? 'string';

        return in_array($guard, ['string', 'numeric', 'date'], true) ? $guard : 'string';
    }

    /**
     *
     * Normalize any option source into a list of allowed answer strings.
     * @return list<string>
     *
     */
    private static function normalizeChoiceList(mixed $value): array
    {
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return [];
            }

            if (str_starts_with($trimmed, '[') || str_starts_with($trimmed, '{')) {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    $value = $decoded;
                }
            }

            if (is_string($value)) {
                return self::uniqueChoices(explode(',', $value));
            }
        }

        if (!is_array($value)) {
            return [];
        }

        return self::uniqueChoices($value);
    }

    /**
     *
     * @param array<int|string, mixed> $items
     * @return list<string>
     *
     */
    private static function uniqueChoices(array $items): array
    {
        $choices = [];

        foreach ($items as $item) {
            $label = self::choiceLabel($item);
            if ($label !== null) {
                $choices[$label] = true;
            }
        }

        return array_keys($choices);
    }

    private static function choiceLabel(mixed $item): ?string
    {
        if (is_string($item) || is_int($item) || is_float($item)) {
            $label = trim((string) $item);

            return $label === '' ? null : $label;
        }

        if (!is_array($item)) {
            return null;
        }

        foreach (['label', 'value', 'text', 'name'] as $key) {
            $candidate = $item[$key] ?? null;
            if (is_string($candidate) || is_int($candidate) || is_float($candidate)) {
                $label = trim((string) $candidate);
                if ($label !== '') {
                    return $label;
                }
            }
        }

        return null;
    }
}
