<?php

namespace App\Support;

use App\Enums\FormPurpose;
use App\Models\Form;
use App\Models\FormField;
use App\Rules\FormDateRange;
use App\Rules\JakartaDateTime;
use App\Services\Du\DuFormCourseResolver;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class FormFieldsRequestValidation
{
    /**
     * Batas jumlah field per snapshot. Melindungi endpoint dari payload patologis;
     * 500 field masih jauh di bawah batas memori yang terukur.
     */
    public const MAX_FIELDS = 500;

    /** `metadata.maxLength` limits mirror the frontend builder contract. */
    public const MAX_LENGTH_LIMITS = [
        'short_text' => 1000,
        'long_text' => 10000,
    ];

    /** Batas atas global untuk rule `maxLength` (batas tipe terpanjang). */
    private const MAX_LENGTH_GLOBAL_MAX = 10000;

    /** MIME types supported by the form upload validator and builder allowlist. */
    private const UPLOAD_ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
        'application/pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'text/csv',
        'text/plain',
    ];

    /** Reserved keys cannot be shadowed by dynamic form fields.
     * @var list<string>
     */
    public const RESERVED_FIELD_NAMES = ['team_member_emails', '_token', '_method'];

    /** Prefix reserved for bundle participant slot inputs (`bundle__name__0`). */
    public const RESERVED_FIELD_NAME_PREFIX = 'bundle__';

    /** Characters Laravel validation interprets as paths/wildcards. */
    private const PATH_SEPARATOR_CHARACTERS = ['.', '*'];

    /**
     *
     * Validation rules for each entry in the `fields` array (dashboard / API).
     *
     * @return array<string, mixed>
     *
     */
    public static function nestedFieldRules(): array
    {
        return array_merge(
            self::fieldBodyRules(),
            self::fieldGlobalMetadataRules(),
            self::fieldRulesMetadataRules(),
            self::fieldUploadMetadataRules(),
        );
    }

    /**
     *
     * @return array<string, mixed>
     *
     */
    public static function fieldBodyRules(): array
    {
        return [
            'fields.*.id' => 'nullable|uuid',
            'fields.*.label' => 'required|string|max:100',
            'fields.*.description' => 'nullable|string|max:1000',
            'fields.*.name' => 'required|string|max:100',
            'fields.*.type' => ['required', 'string', Rule::in(FormFieldTypeMapping::API_TYPES)],
            'fields.*.metadata' => 'required|array',
            'fields.*.order' => 'required|integer|min:0',
            'fields.*.is_append' => 'sometimes|boolean',
        ];
    }

    /**
     *
     * @return array<string, mixed>
     *
     */
    public static function fieldGlobalMetadataRules(): array
    {
        return [
            'fields.*.metadata.placeholder' => 'nullable',
            'fields.*.metadata.type' => [
                'required_if:fields.*.type,input',
                'prohibited_unless:fields.*.type,input',
                Rule::in(FieldInputPatterns::METADATA_TYPES),
            ],
            'fields.*.metadata.is_multiple' => [
                'required_if:fields.*.type,select',
                'prohibited_unless:fields.*.type,select,checkbox,radio',
                'boolean',
            ],
            'fields.*.metadata.options' => 'nullable',
            'fields.*.metadata.options.*' => 'array',
            'fields.*.metadata.options.*.id' => 'required|string|max:100',
            'fields.*.metadata.options.*.label' => 'required|string|max:100',
            'fields.*.metadata.options.*.image' => 'nullable|string|max:2048',
            'fields.*.metadata.options.*.description' => 'nullable|string|max:1000',
            'fields.*.metadata.options.*.price' => 'nullable|integer|min:0',
            'fields.*.metadata.options.*.quota' => 'nullable|integer|min:0',
        ];
    }

    /**
     *
     * @return array<string, mixed>
     *
     */
    public static function fieldRulesMetadataRules(): array
    {
        return [
            'fields.*.metadata.duplicatable' => 'nullable|boolean',
            'fields.*.metadata.builderType' => [
                'nullable',
                'string',
                Rule::in(FormFieldTypeMapping::builderTypes()),
            ],
            'fields.*.metadata.validationPreset' => [
                'nullable',
                'string',
                Rule::in(['birth_date']),
            ],
            'fields.*.metadata.withTime' => 'nullable|boolean',
            'fields.*.metadata.range' => 'nullable|boolean',
            'fields.*.metadata.searchable' => 'nullable|boolean',
            'fields.*.metadata.minAge' => 'nullable|integer|min:0',
            'fields.*.metadata.maxAge' => 'nullable|integer|min:0',
            'fields.*.metadata.optionChoices' => 'nullable|array',
            'fields.*.metadata.policyVersion' => 'nullable|string|max:100',
            'fields.*.metadata.policyUrl' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'fields.*.metadata.policyText' => 'nullable|string',
            'fields.*.metadata.scaleMin' => 'nullable|integer',
            'fields.*.metadata.scaleMax' => 'nullable|integer',
            'fields.*.metadata.center' => 'nullable|array',
            'fields.*.metadata.center.lat' => 'nullable|numeric|between:-90,90',
            'fields.*.metadata.center.lng' => 'nullable|numeric|between:-180,180',
            'fields.*.metadata.radiusMeters' => 'nullable|integer|min:0',
            'fields.*.metadata.minLabel' => 'nullable|string|max:100',
            'fields.*.metadata.maxLabel' => 'nullable|string|max:100',
            'fields.*.metadata.middleLabel' => 'nullable|string|max:100',
            'fields.*.metadata.rows' => 'nullable|array',
            'fields.*.metadata.rows.*' => 'array',
            'fields.*.metadata.rows.*.id' => 'required|string|max:100',
            'fields.*.metadata.rows.*.label' => 'required|string|max:255',
            'fields.*.metadata.columns' => 'nullable|array',
            'fields.*.metadata.columns.*' => 'array',
            'fields.*.metadata.columns.*.id' => 'required|string|max:100',
            'fields.*.metadata.columns.*.label' => 'required|string|max:255',
            'fields.*.metadata.requiredPerRow' => 'nullable|boolean',
            // Integrasi redeem DU pada field kelas: flag, peta opsi→course, dan
            // subset course sistem memakai metadata, bukan kolom baru.
            'fields.*.metadata.du_redeem_enabled' => 'nullable|boolean',
            'fields.*.metadata.du_option_map' => 'nullable|array',
            'fields.*.metadata.selected_course_uids' => 'nullable|array',
            'fields.*.metadata.content' => 'nullable',
            'fields.*.metadata.maxStars' => 'nullable',
            'fields.*.metadata.maxLength' => 'nullable|integer|min:1|max:'.self::MAX_LENGTH_GLOBAL_MAX,
            // Harga form: integer rupiah pada field tampilan (heading/price).
            'fields.*.metadata.price' => 'nullable|integer|min:0',
            // Format isian pilihan admin; nilainya harus salah satu subtype ketat yang didukung.
            'fields.*.metadata.rules.format' => [
                'nullable',
                'string',
                Rule::in(['number', 'tel', 'email', 'nik', 'nim', 'postal_code', 'currency']),
            ],
            // Hanya path storage / URL publik (hasil endpoint upload builder).
            // Data URL (data:...) ditolak di after-validation agar payload tetap kecil.
            'fields.*.metadata.bannerUrl' => 'nullable|string',
            'fields.*.metadata.bannerFileName' => 'nullable|string',
            // Gambar konten builder: wajib diunggah via POST .../images, lalu
            // simpan path/URL hasilnya di imageUrl (bukan data: URL).
            'fields.*.metadata.imageUrl' => 'nullable|string|max:2048',
            'fields.*.metadata.imageCaption' => 'nullable|string|max:500',
            'fields.*.metadata.imageAlt' => 'nullable|string|max:500',
            'fields.*.metadata.alt' => 'nullable|string|max:500',
            'fields.*.metadata.caption' => 'nullable|string|max:500',
            'fields.*.metadata.formBanner' => 'nullable|boolean',
            'fields.*.metadata.accepts' => 'nullable|string',
            'fields.*.metadata.sectionId' => 'nullable|string|max:100',

            'fields.*.metadata.rules' => 'nullable|array',

            'fields.*.metadata.rules.required' => 'nullable|boolean',

            'fields.*.metadata.rules.min' => [
                'nullable',
                'integer',
                'min:0',
                'prohibited_unless:fields.*.type,input,textarea,datePicker',
            ],
            'fields.*.metadata.rules.max' => [
                'nullable',
                'integer',
                'min:0',
                'gte:fields.*.metadata.rules.min',
                'prohibited_unless:fields.*.type,input,textarea,datePicker',
            ],

            'fields.*.metadata.rules.regex' => [
                'nullable',
                'string',
                'prohibited_unless:fields.*.type,input',
            ],

            'fields.*.metadata.rules.in' => [
                'nullable',
                'string',
                'prohibited_unless:fields.*.type,select,radio,checkbox',
            ],

            'fields.*.metadata.rules.multiple' => [
                'nullable',
                'boolean',
                'prohibited_unless:fields.*.type,select,fileUpload',
            ],

            'fields.*.metadata.rules.min_date' => [
                'nullable',
                'date',
                'prohibited_unless:fields.*.type,datePicker',
            ],
            'fields.*.metadata.rules.max_date' => [
                'nullable',
                'date',
                'prohibited_unless:fields.*.type,datePicker',
            ],

            'fields.*.metadata.rules.mimes' => [
                'nullable',
                'string',
                'prohibited_unless:fields.*.type,fileUpload',
            ],
            'fields.*.metadata.rules.max_size' => [
                'nullable',
                'integer',
                'min:1',
                'prohibited_unless:fields.*.type,fileUpload',
            ],
        ];
    }

    /**
     *
     * Validation rules for upload metadata persisted by the builder.
     * @return array<string, mixed>
     *
     */
    public static function fieldUploadMetadataRules(): array
    {
        $maxFiles = max(1, (int) config('events.forms.upload_max_files', 5));
        $maxTotalSizeKb = max(1, (int) config('events.forms.upload_max_total_size_kb', 20 * 1024));

        return [
            'fields.*.metadata.multiple' => [
                'nullable',
                'boolean',
                'prohibited_unless:fields.*.type,fileUpload,datePicker',
            ],
            'fields.*.metadata.allowed_mime_types' => [
                'nullable',
                'array',
                'min:1',
                'max:'.count(self::UPLOAD_ALLOWED_MIME_TYPES),
                'prohibited_unless:fields.*.type,fileUpload',
            ],
            'fields.*.metadata.allowed_mime_types.*' => [
                'string',
                Rule::in(self::UPLOAD_ALLOWED_MIME_TYPES),
            ],
            'fields.*.metadata.max_files' => [
                'nullable',
                'integer',
                'min:1',
                'max:'.$maxFiles,
                'prohibited_unless:fields.*.type,fileUpload',
            ],
            'fields.*.metadata.max_total_size_kb' => [
                'nullable',
                'integer',
                'min:1',
                'max:'.$maxTotalSizeKb,
                'prohibited_unless:fields.*.type,fileUpload',
            ],
        ];
    }

    /** Draft autosave may omit purpose when `$requirePurpose` is false.
     * @return array<string, mixed>
     */
    public static function formMetadataRules(bool $requirePurpose = true): array
    {
        return [
            'metadata' => 'nullable|array',
            'metadata.purpose' => $requirePurpose
                ? ['required', 'string', Rule::enum(FormPurpose::class)]
                : ['nullable', Rule::enum(FormPurpose::class)],
            'metadata.requires_form_id' => ['nullable', 'uuid'],
            'metadata.registration_mode' => ['nullable', 'string', Rule::in(['single', 'bundle', 'team'])],
            'metadata.max_team_size' => 'nullable|integer|min:1|max:10000',
            'metadata.team_size' => 'nullable|integer|min:1|max:10000',
            'metadata.allow_multiple_submissions' => 'nullable|boolean',
            'metadata.allow_guest_submissions' => 'nullable|boolean',
            'metadata.max_submissions' => ['nullable', 'regex:/^[0-9]+$/D', 'integer', 'min:1', 'max:10000'],
            'metadata.sections' => 'nullable|array|min:1',
            'metadata.sections.*.id' => 'required|string|max:100|distinct',
            'metadata.sections.*.title' => 'required|string|max:100',
            'metadata.referral_position' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'metadata.meeting_schedule_enabled' => ['nullable', 'boolean'],
        ];
    }

    /** Post-validation: date range order, name uniqueness, radio/checkbox choices, and form metadata purpose / prerequisite constraints. */
    public static function afterForFields(Validator $v, Request $request, ?Form $form, ?string $eventId = null): void
    {
        $v->after(function (Validator $validator) use ($request, $form, $eventId): void {
            self::validateFormMetadataConstraints($validator, $request, $form, $eventId);

            $fields = $validator->getData()['fields'] ?? $request->input('fields', []);
            if (!is_array($fields)) {
                return;
            }

            $formMetadata = $form?->metadata;
            $registrationMode = is_array($formMetadata)
                ? strtolower((string) ($formMetadata['registration_mode'] ?? ''))
                : '';

            $slotPickerIndexes = [];
            foreach ($fields as $index => $field) {
                if (
                    is_array($field)
                    && is_array($field['metadata'] ?? null)
                    && FormFieldTypeMapping::builderTypeFromMetadata($field['metadata']) === 'slot_picker'
                ) {
                    $slotPickerIndexes[] = $index;
                }
            }

            foreach (array_slice($slotPickerIndexes, 1) as $index) {
                $validator->errors()->add(
                    "fields.{$index}.metadata.builderType",
                    'A form can contain only one slot picker field.'
                );
            }

            foreach ($fields as $index => $field) {
                if (!is_array($field)) {
                    continue;
                }

                $name = $field['name'] ?? null;
                if (is_string($name) && $name !== '') {
                    $problem = self::fieldNameProblem($name);
                    if ($problem !== null) {
                        $validator->errors()->add("fields.{$index}.name", $problem);
                    }
                }

                $metadata = $field['metadata'] ?? null;
                if (is_array($metadata)) {
                    $builderType = FormFieldTypeMapping::builderTypeFromMetadata($metadata);
                    $apiType = $field['type'] ?? null;
                    $options = $metadata['options'] ?? null;

                    if ($builderType === 'choice_cards') {
                        self::validateChoiceCardsMetadata($validator, $field, $metadata, $index, $form);
                    } elseif ($builderType === 'slot_picker') {
                        self::validateSlotPickerMetadata($validator, $field, $metadata, $index);
                    } elseif (
                        $options !== null
                        && (
                            ! in_array($apiType, ['radio', 'checkbox'], true)
                            || ! is_string($options)
                        )
                    ) {
                        $validator->errors()->add(
                            "fields.{$index}.metadata.options",
                            'Options must be a string for regular radio and checkbox fields.'
                        );
                    }

                    if ($builderType === 'consent') {
                        if (($field['type'] ?? null) !== 'checkbox') {
                            $validator->errors()->add(
                                "fields.{$index}.type",
                                'Consent fields must use the checkbox API type.'
                            );
                        }

                        foreach (['policyVersion', 'policyText'] as $requiredPolicyValue) {
                            $value = $metadata[$requiredPolicyValue] ?? null;
                            if (! is_string($value) || trim($value) === '') {
                                $validator->errors()->add(
                                    "fields.{$index}.metadata.{$requiredPolicyValue}",
                                    'Consent fields must define a non-empty policy version and text.'
                                );
                            }
                        }

                        if ($registrationMode === 'team' && ! filter_var($field['is_append'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                            $validator->errors()->add(
                                "fields.{$index}.is_append",
                                'Consent fields in team forms must be answered by each participant.'
                            );
                        }

                        if ($registrationMode === 'bundle' && ! filter_var($metadata['duplicatable'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                            $validator->errors()->add(
                                "fields.{$index}.metadata.duplicatable",
                                'Consent fields in bundle forms must be answered by each participant.'
                            );
                        }
                    }

                    if ($builderType === 'scale') {
                        if (($field['type'] ?? null) !== 'input') {
                            $validator->errors()->add(
                                "fields.{$index}.type",
                                'Scale fields must use the input API type.'
                            );
                        }

                        if (($metadata['type'] ?? null) !== 'number') {
                            $validator->errors()->add(
                                "fields.{$index}.metadata.type",
                                'Scale fields must use the number input subtype.'
                            );
                        }

                        $minimum = filter_var($metadata['scaleMin'] ?? null, FILTER_VALIDATE_INT);
                        $maximum = filter_var($metadata['scaleMax'] ?? null, FILTER_VALIDATE_INT);

                        if ($minimum === false) {
                            $validator->errors()->add(
                                "fields.{$index}.metadata.scaleMin",
                                'Scale fields must define an integer minimum.'
                            );
                        }

                        if ($maximum === false) {
                            $validator->errors()->add(
                                "fields.{$index}.metadata.scaleMax",
                                'Scale fields must define an integer maximum.'
                            );
                        }

                        if ($minimum !== false && $maximum !== false) {
                            if ($minimum >= $maximum) {
                                $validator->errors()->add(
                                    "fields.{$index}.metadata.scaleMax",
                                    'The scale maximum must be greater than its minimum.'
                                );
                            } elseif ($maximum - $minimum + 1 > 5) {
                                $validator->errors()->add(
                                    "fields.{$index}.metadata.scaleMax",
                                    'A scale range cannot contain more than 5 points.'
                                );
                            }
                        }
                    }

                    if ($builderType === 'location_picker') {
                        self::validateLocationPickerMetadata($validator, $field, $metadata, $index);
                    }

                    if ($builderType === 'matrix') {
                        if (($field['type'] ?? null) !== 'checkbox') {
                            $validator->errors()->add(
                                "fields.{$index}.type",
                                'Matrix fields must use the checkbox API type.'
                            );
                        }

                        foreach (['rows', 'columns'] as $choiceGroup) {
                            $choices = $metadata[$choiceGroup] ?? null;
                            $groupPath = "fields.{$index}.metadata.{$choiceGroup}";

                            if (! is_array($choices) || ! array_is_list($choices) || $choices === []) {
                                $validator->errors()->add(
                                    $groupPath,
                                    'Matrix fields must define a non-empty list of rows and columns.'
                                );

                                continue;
                            }

                            $seenIds = [];
                            foreach ($choices as $choiceIndex => $choice) {
                                if (! is_array($choice)) {
                                    continue;
                                }

                                $id = $choice['id'] ?? null;
                                $label = $choice['label'] ?? null;
                                if (! is_string($id) || trim($id) === '') {
                                    $validator->errors()->add(
                                        "{$groupPath}.{$choiceIndex}.id",
                                        'Matrix row and column IDs must not be empty.'
                                    );
                                } elseif (isset($seenIds[trim($id)])) {
                                    $validator->errors()->add(
                                        $groupPath,
                                        'Matrix row and column IDs must be unique within their group.'
                                    );
                                } else {
                                    $seenIds[trim($id)] = true;
                                }

                                if (! is_string($label) || trim($label) === '') {
                                    $validator->errors()->add(
                                        "{$groupPath}.{$choiceIndex}.label",
                                        'Matrix row and column labels must not be empty.'
                                    );
                                }
                            }
                        }
                    }

                    $fieldRules = $metadata['rules'] ?? null;
                    $fieldFormat = is_array($fieldRules) ? ($fieldRules['format'] ?? null) : null;
                    if (
                        $fieldFormat === 'currency'
                        && (($field['type'] ?? null) !== 'input' || ($metadata['type'] ?? null) !== 'number')
                    ) {
                        $validator->errors()->add(
                            "fields.{$index}.metadata.rules.format",
                            'Currency format is only valid for number input fields.'
                        );
                    }

                    $validationPreset = $metadata['validationPreset'] ?? null;
                    $withTime = filter_var($metadata['withTime'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $isDateRange = filter_var($metadata['range'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $isSearchableDropdown = filter_var($metadata['searchable'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $isMultiDate = filter_var($metadata['multiple'] ?? false, FILTER_VALIDATE_BOOLEAN)
                        && ($field['type'] ?? null) === 'datePicker';
                    $minimumAge = $metadata['minAge'] ?? null;
                    $maximumAge = $metadata['maxAge'] ?? null;
                    $hasAgeBounds = ($minimumAge !== null && $minimumAge !== '')
                        || ($maximumAge !== null && $maximumAge !== '');

                    if (
                        $validationPreset === 'birth_date'
                        && (($field['type'] ?? null) !== 'datePicker' || $builderType !== 'date')
                    ) {
                        $validator->errors()->add(
                            "fields.{$index}.metadata.validationPreset",
                            'The birth date preset is only valid for date fields.'
                        );
                    }

                    if ($withTime && (($field['type'] ?? null) !== 'datePicker' || $builderType !== 'date')) {
                        $validator->errors()->add(
                            "fields.{$index}.metadata.withTime",
                            'The withTime option is only valid for date fields.'
                        );
                    }

                    if ($withTime && $validationPreset === 'birth_date') {
                        $validator->errors()->add(
                            "fields.{$index}.metadata.withTime",
                            'The birth date preset cannot be combined with the withTime option.'
                        );
                    }

                    if ($isDateRange && (($field['type'] ?? null) !== 'datePicker' || $builderType !== 'date')) {
                        $validator->errors()->add(
                            "fields.{$index}.metadata.range",
                            'The range option is only valid for date fields.'
                        );
                    }

                    if ($isDateRange && ($withTime || $validationPreset === 'birth_date')) {
                        $validator->errors()->add(
                            "fields.{$index}.metadata.range",
                            'The range option cannot be combined with withTime or the birth date preset.'
                        );
                    }

                    if ($isMultiDate && $builderType !== 'date') {
                        $validator->errors()->add(
                            "fields.{$index}.metadata.multiple",
                            'Multiple dates are only valid for date builder fields.'
                        );
                    }

                    if ($isMultiDate && ($withTime || $isDateRange || $validationPreset === 'birth_date')) {
                        $validator->errors()->add(
                            "fields.{$index}.metadata.multiple",
                            'Multiple dates cannot be combined with withTime, range, or the birth date preset.'
                        );
                    }

                    if ($isSearchableDropdown) {
                        $isDropdown = ($field['type'] ?? null) === 'select'
                            && $builderType === 'dropdown';
                        $isMultipleSelect = filter_var(
                            $metadata['is_multiple'] ?? false,
                            FILTER_VALIDATE_BOOLEAN,
                        );
                        $dynamicOptionSource = is_string($metadata['options_source'] ?? null)
                            && trim($metadata['options_source']) !== '';

                        if (! $isDropdown || $isMultipleSelect || $dynamicOptionSource) {
                            $validator->errors()->add(
                                "fields.{$index}.metadata.searchable",
                                'Searchable is only valid for a static single-select dropdown.'
                            );
                        }

                        $optionChoices = $metadata['optionChoices'] ?? null;
                        if (! is_array($optionChoices) || ! array_is_list($optionChoices) || $optionChoices === []) {
                            $validator->errors()->add(
                                "fields.{$index}.metadata.optionChoices",
                                'Searchable dropdowns must define static options with unique ids and labels.'
                            );
                        } else {
                            $seenOptionIds = [];
                            foreach ($optionChoices as $optionIndex => $optionChoice) {
                                $optionId = is_array($optionChoice) ? ($optionChoice['id'] ?? null) : null;
                                $optionLabel = is_array($optionChoice) ? ($optionChoice['label'] ?? null) : null;
                                $hasValidId = is_string($optionId) && trim($optionId) !== '';
                                $hasValidLabel = is_string($optionLabel) && trim($optionLabel) !== '';

                                if (! $hasValidId || ! $hasValidLabel) {
                                    $validator->errors()->add(
                                        "fields.{$index}.metadata.optionChoices.{$optionIndex}",
                                        'Each searchable dropdown option must have a non-empty id and label.'
                                    );

                                    continue;
                                }

                                $normalizedOptionId = trim($optionId);
                                if (isset($seenOptionIds[$normalizedOptionId])) {
                                    $validator->errors()->add(
                                        "fields.{$index}.metadata.optionChoices.{$optionIndex}.id",
                                        'Searchable dropdown option ids must be unique.'
                                    );

                                    continue;
                                }

                                $seenOptionIds[$normalizedOptionId] = true;
                            }
                        }
                    }

                    if (($isDateRange || $isMultiDate) && is_array($fieldRules)) {
                        foreach (['min_date', 'max_date'] as $dateBound) {
                            $bound = $fieldRules[$dateBound] ?? null;
                            if (is_string($bound) && $bound !== '' && FormDateRange::parseDate($bound) === null) {
                                $validator->errors()->add(
                                    "fields.{$index}.metadata.rules.{$dateBound}",
                                    'Date field bounds must use the YYYY-MM-DD format.'
                                );
                            }
                        }
                    }

                    $isCountBoundSupported = in_array($field['type'] ?? null, ['input', 'textarea'], true)
                        || ($isMultiDate && $builderType === 'date');
                    if (is_array($fieldRules)) {
                        foreach (['min', 'max'] as $countBound) {
                            $bound = $fieldRules[$countBound] ?? null;
                            if ($bound !== null && $bound !== '' && ! $isCountBoundSupported) {
                                $validator->errors()->add(
                                    "fields.{$index}.metadata.rules.{$countBound}",
                                    'Selection count bounds are only valid for multi-date fields or text inputs.'
                                );
                            }
                        }

                        $minimumCount = filter_var($fieldRules['min'] ?? null, FILTER_VALIDATE_INT);
                        $maximumCount = filter_var($fieldRules['max'] ?? null, FILTER_VALIDATE_INT);
                        if (
                            $isCountBoundSupported
                            && $minimumCount !== false
                            && $maximumCount !== false
                            && (
                                ($isMultiDate && $maximumCount < $minimumCount)
                                || (! $isMultiDate && $maximumCount <= $minimumCount)
                            )
                        ) {
                            $validator->errors()->add(
                                "fields.{$index}.metadata.rules.max",
                                $isMultiDate
                                    ? 'The maximum number of selected dates must be greater than or equal to the minimum.'
                                    : 'The maximum value must be greater than the minimum value.'
                            );
                        }
                    }

                    if ($withTime && is_array($fieldRules)) {
                        foreach (['min_date', 'max_date'] as $dateBound) {
                            $bound = $fieldRules[$dateBound] ?? null;
                            if (is_string($bound) && $bound !== '' && JakartaDateTime::parse($bound) === null) {
                                $validator->errors()->add(
                                    "fields.{$index}.metadata.rules.{$dateBound}",
                                    'Datetime bounds must use ISO 8601 with the +07:00 offset.'
                                );
                            }
                        }
                    }

                    if ($hasAgeBounds && $validationPreset !== 'birth_date') {
                        foreach (['minAge', 'maxAge'] as $ageKey) {
                            if (($metadata[$ageKey] ?? null) !== null && ($metadata[$ageKey] ?? '') !== '') {
                                $validator->errors()->add(
                                    "fields.{$index}.metadata.{$ageKey}",
                                    "The {$ageKey} value requires the birth date validation preset."
                                );
                            }
                        }
                    }

                    $validatedMinimumAge = filter_var(
                        $minimumAge,
                        FILTER_VALIDATE_INT,
                        ['options' => ['min_range' => 0]],
                    );
                    $validatedMaximumAge = filter_var(
                        $maximumAge,
                        FILTER_VALIDATE_INT,
                        ['options' => ['min_range' => 0]],
                    );

                    if (
                        $validatedMinimumAge !== false
                        && $validatedMaximumAge !== false
                        && $validatedMinimumAge > $validatedMaximumAge
                    ) {
                        $validator->errors()->add(
                            "fields.{$index}.metadata.maxAge",
                            'The maximum age must be greater than or equal to the minimum age.'
                        );
                    }
                }

                $maxLength = $field['metadata']['maxLength'] ?? null;
                if (is_numeric($maxLength)) {
                    $builderType = FormFieldTypeMapping::builderTypeFromMetadata($field['metadata'] ?? null);
                    $limit = self::MAX_LENGTH_LIMITS[$builderType ?? ''] ?? null;

                    if ($limit !== null && (int) $maxLength > $limit) {
                        $validator->errors()->add(
                            "fields.{$index}.metadata.maxLength",
                            "Maksimal karakter untuk field ini adalah {$limit}."
                        );
                    }
                }

                if (($field['type'] ?? '') === 'datePicker') {
                    $min = $field['metadata']['rules']['min_date'] ?? null;
                    $max = $field['metadata']['rules']['max_date'] ?? null;
                    $withTime = filter_var($field['metadata']['withTime'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $isDateRange = filter_var($field['metadata']['range'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $isMultiDate = filter_var($field['metadata']['multiple'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $minimum = $withTime
                        ? JakartaDateTime::parse($min)
                        : (($isDateRange || $isMultiDate) ? FormDateRange::parseDate($min) : null);
                    $maximum = $withTime
                        ? JakartaDateTime::parse($max)
                        : (($isDateRange || $isMultiDate) ? FormDateRange::parseDate($max) : null);
                    $isOutOfOrder = false;

                    if (($withTime || $isDateRange || $isMultiDate) && $minimum !== null && $maximum !== null) {
                        $isOutOfOrder = $maximum < $minimum;
                    } elseif (! $withTime && ! $isDateRange && ! $isMultiDate && is_string($min) && $min !== '' && is_string($max) && $max !== '') {
                        $isOutOfOrder = strtotime($max) < strtotime($min);
                    }

                    if ($isOutOfOrder) {
                        $validator->errors()->add(
                            "fields.{$index}.metadata.rules.max_date",
                            "Tanggal maksimal tidak boleh lebih kecil dari tanggal minimal ({$min})."
                        );
                    }
                }

                $type = $field['type'] ?? '';
                if ($type === 'radio' || $type === 'checkbox') {
                    $meta = $field['metadata'] ?? [];
                    if (!is_array($meta)) {
                        continue;
                    }
                    $builderType = FormFieldTypeMapping::builderTypeFromMetadata($meta);
                    if (in_array($builderType, ['consent', 'choice_cards'], true)) {
                        continue;
                    }
                    if ($builderType === 'matrix') {
                        continue;
                    }
                    $rules = $meta['rules'] ?? [];
                    $in = is_array($rules) ? ($rules['in'] ?? null) : null;
                    $options = $meta['options'] ?? null;
                    $choices = $meta['optionChoices'] ?? null;
                    $hasIn = is_string($in) && trim($in) !== '';
                    $hasOptions = is_string($options) && trim($options) !== '';
                    $hasChoices = is_array($choices) && count($choices) > 0;
                    if (!$hasIn && !$hasOptions && !$hasChoices) {
                        $validator->errors()->add(
                            "fields.{$index}.metadata",
                            'Radio and checkbox fields must define options (rules.in), metadata.options, or metadata.optionChoices.'
                        );
                    }

                }
            }

            $names = collect($fields)->pluck('name')->filter(fn ($n) => $n !== null && $n !== '')->map(fn ($n) => (string) $n);
            if ($names->count() !== $names->unique()->count()) {
                $validator->errors()->add('fields', __('validation.distinct', ['attribute' => 'name']));
            }

            foreach ($fields as $index => $field) {
                if (!is_array($field)) {
                    continue;
                }
                $meta = $field['metadata'] ?? null;
                if (!is_array($meta)) {
                    continue;
                }
                // Gambar/banner builder harus berupa path/URL hasil upload,
                // bukan data: URL (base64 inline membengkakkan payload JSON).
                foreach (['imageUrl', 'bannerUrl'] as $urlKey) {
                    $value = $meta[$urlKey] ?? null;
                    if (is_string($value) && str_starts_with(strtolower(ltrim($value)), 'data:')) {
                        $validator->errors()->add(
                            "fields.{$index}.metadata.{$urlKey}",
                            "The {$urlKey} must be an uploaded file path or URL, not a data: URL."
                        );
                    }
                }
            }

            if ($form === null) {
                self::validatePriceField($validator, $fields, self::resolvedPurpose($request, null));

                return;
            }

            self::validatePriceField($validator, $fields, self::resolvedPurpose($request, $form));

            // Satu query untuk seluruh nama yang sudah tersimpan: pengecekan konflik per field
            // sebelumnya menembak satu `exists()` per baris dan menjadi biaya terbesar pada form besar.
            $existingNameOwners = [];
            foreach (FormField::query()->where('form_id', $form->id)->get(['id', 'name']) as $existingField) {
                $existingNameOwners[(string) $existingField->name][] = (string) $existingField->id;
            }

            foreach ($fields as $index => $field) {
                if (!is_array($field)) {
                    continue;
                }
                $name = $field['name'] ?? null;
                if (!is_string($name) || $name === '') {
                    continue;
                }

                // Identitas field sistem D-Kelas ditegakkan server (`ensure`/`enforceSnapshotIdentity`);
                // klien boleh mengirim id baru setelah keluar-masuk D-Kelas.
                if ($name === DuFormCourseResolver::SYSTEM_FIELD_NAME) {
                    continue;
                }

                $id = $field['id'] ?? null;
                $currentId = is_string($id) ? $id : '';

                foreach ($existingNameOwners[$name] ?? [] as $ownerId) {
                    if ($ownerId === $currentId) {
                        continue;
                    }

                    $validator->errors()->add(
                        "fields.{$index}.name",
                        __('validation.field_name_conflict', ['value' => $name]),
                    );

                    break;
                }
            }
        });
    }

    /**
     * Validate the one-option-per-card metadata shape and ensure image references
     * point to the existing, size-checked form image upload path.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $metadata
     */
    private static function validateChoiceCardsMetadata(
        Validator $validator,
        array $field,
        array $metadata,
        int|string $index,
        ?Form $form,
    ): void {
        if (($field['type'] ?? null) !== 'radio') {
            $validator->errors()->add(
                "fields.{$index}.type",
                'Choice card fields must use the radio API type.'
            );
        }

        $options = $metadata['options'] ?? null;
        if (! is_array($options) || ! array_is_list($options) || $options === []) {
            $validator->errors()->add(
                "fields.{$index}.metadata.options",
                'Choice card fields must define a non-empty list of options.'
            );

            return;
        }

        $seenIds = [];
        foreach ($options as $optionIndex => $option) {
            if (! is_array($option)) {
                continue;
            }

            $id = $option['id'] ?? null;
            if (! is_string($id) || trim($id) === '') {
                $validator->errors()->add(
                    "fields.{$index}.metadata.options.{$optionIndex}.id",
                    'Each choice card option must have a non-empty ID.'
                );
            } elseif (isset($seenIds[trim($id)])) {
                $validator->errors()->add(
                    "fields.{$index}.metadata.options.{$optionIndex}.id",
                    'Choice card option IDs must be unique.'
                );
            } else {
                $seenIds[trim($id)] = true;
            }

            $label = $option['label'] ?? null;
            if (! is_string($label) || trim($label) === '') {
                $validator->errors()->add(
                    "fields.{$index}.metadata.options.{$optionIndex}.label",
                    'Each choice card option must have a non-empty label.'
                );
            }

            $image = $option['image'] ?? null;
            if (is_string($image) && trim($image) !== '' && ! self::isFormImagePath($image, $form)) {
                $validator->errors()->add(
                    "fields.{$index}.metadata.options.{$optionIndex}.image",
                    'Choice card images must use an uploaded image from this form.'
                );
            }
        }
    }

    /**
     * Slot choices are generated from persisted form sessions, never supplied by the builder.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $metadata
     */
    private static function validateSlotPickerMetadata(
        Validator $validator,
        array $field,
        array $metadata,
        int|string $index,
    ): void {
        if (($field['type'] ?? null) !== 'select') {
            $validator->errors()->add(
                "fields.{$index}.type",
                'Slot picker fields must use the select API type.'
            );
        }

        if (filter_var($metadata['is_multiple'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $validator->errors()->add(
                "fields.{$index}.metadata.is_multiple",
                'Slot picker fields allow one session per participant.'
            );
        }

        $options = $metadata['options'] ?? null;
        if ($options !== null && $options !== []) {
            $validator->errors()->add(
                "fields.{$index}.metadata.options",
                'Slot picker options are generated from form sessions.'
            );
        }

        if (filter_var($field['is_append'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $validator->errors()->add(
                "fields.{$index}.is_append",
                'A group uses one shared slot picker selection.'
            );
        }

        if (filter_var($metadata['duplicatable'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $validator->errors()->add(
                "fields.{$index}.metadata.duplicatable",
                'A group uses one shared slot picker selection.'
            );
        }
    }

    /**
     * Validate the input type and optional geofence configuration for a location field.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $metadata
     */
    private static function validateLocationPickerMetadata(
        Validator $validator,
        array $field,
        array $metadata,
        int|string $index,
    ): void {
        if (($field['type'] ?? null) !== 'input') {
            $validator->errors()->add(
                "fields.{$index}.type",
                'Location picker fields must use the input API type.'
            );
        }

        if (($metadata['type'] ?? null) !== 'text') {
            $validator->errors()->add(
                "fields.{$index}.metadata.type",
                'Location picker fields must use the text input subtype.'
            );
        }

        $fieldRules = $metadata['rules'] ?? null;
        if (is_array($fieldRules)) {
            foreach (['format', 'min', 'max'] as $unsupportedRule) {
                if (isset($fieldRules[$unsupportedRule]) && $fieldRules[$unsupportedRule] !== '') {
                    $validator->errors()->add(
                        "fields.{$index}.metadata.rules.{$unsupportedRule}",
                        'Location picker fields do not support scalar format or value bounds.'
                    );
                }
            }
        }

        $center = $metadata['center'] ?? null;
        $hasRadius = array_key_exists('radiusMeters', $metadata)
            && $metadata['radiusMeters'] !== null
            && $metadata['radiusMeters'] !== '';
        $hasCenter = is_array($center) && $center !== [];

        if ($hasRadius && ! $hasCenter) {
            $validator->errors()->add(
                "fields.{$index}.metadata.center",
                'A radius limit requires a center with latitude and longitude.'
            );

            return;
        }

        if (! $hasCenter) {
            return;
        }

        foreach (['lat', 'lng'] as $coordinate) {
            if (! array_key_exists($coordinate, $center) || $center[$coordinate] === null || $center[$coordinate] === '') {
                $validator->errors()->add(
                    "fields.{$index}.metadata.center.{$coordinate}",
                    'A radius limit requires both center coordinates.'
                );
            }
        }
    }

    private static function isFormImagePath(string $path, ?Form $form): bool
    {
        $segments = explode('/', $path);
        if (count($segments) !== 3 || $segments[0] !== 'form-images' || ! \Illuminate\Support\Str::isUuid($segments[1])) {
            return false;
        }

        if ($form !== null && $segments[1] !== (string) $form->id) {
            return false;
        }

        return preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/D', $segments[2]) === 1
            && ! str_contains($segments[2], '..');
    }

    /**
     * Harga hanya boleh ada pada form pendaftaran, dan hanya satu field berharga per form.
     *
     * @param  array<int|string, mixed>  $fields
     */
    private static function validatePriceField(Validator $validator, array $fields, FormPurpose $purpose): void
    {
        $pricedIndexes = [];

        foreach ($fields as $index => $field) {
            if (! is_array($field)) {
                continue;
            }

            $builderType = FormFieldTypeMapping::builderTypeFromMetadata($field['metadata'] ?? null);

            // Harga hanya dihitung dari tipe field `price`; tipe lain diabaikan.
            if ($builderType !== 'price') {
                continue;
            }

            $price = $field['metadata']['price'] ?? null;

            if (is_numeric($price) && (int) $price > 0) {
                $pricedIndexes[] = $index;
            }
        }

        if ($pricedIndexes === []) {
            return;
        }

        if (! in_array($purpose, [FormPurpose::Registration, FormPurpose::DKelas], true)) {
            $validator->errors()->add(
                'fields.' . $pricedIndexes[0] . '.metadata.price',
                'Harga hanya untuk form pendaftaran.'
            );
        }

        foreach (array_slice($pricedIndexes, 1) as $index) {
            $validator->errors()->add(
                'fields.' . $index . '.metadata.price',
                'Satu form hanya boleh punya satu harga.'
            );
        }
    }

    /** Tujuan form dari payload, lalu dari model; absen berarti pendaftaran seperti `Form::purpose()`. */
    private static function resolvedPurpose(Request $request, ?Form $form): FormPurpose
    {
        $metadata = $request->input('metadata');
        $raw = is_array($metadata) ? ($metadata['purpose'] ?? null) : null;

        if (! is_string($raw) && $form !== null) {
            $stored = $form->getAttribute('metadata');

            if (! is_array($stored)) {
                $stored = Form::query()->find($form->id)?->metadata;
            }

            $raw = is_array($stored) ? ($stored['purpose'] ?? null) : null;
        }

        return is_string($raw) ? (FormPurpose::tryFrom($raw) ?? FormPurpose::Registration) : FormPurpose::Registration;
    }

    /** Reject names that break the validation/answer boundary. */
    private static function fieldNameProblem(string $name): ?string
    {
        foreach (self::PATH_SEPARATOR_CHARACTERS as $character) {
            if (str_contains($name, $character)) {
                return "Field name \"{$name}\" may not contain \"{$character}\": Laravel validation treats it as a nested path or wildcard.";
            }
        }

        if (in_array($name, self::RESERVED_FIELD_NAMES, true)) {
            return "Field name \"{$name}\" is reserved by the form submission boundary; choose another name.";
        }

        if (str_starts_with($name, self::RESERVED_FIELD_NAME_PREFIX)) {
            return "Field name \"{$name}\" may not start with \"".self::RESERVED_FIELD_NAME_PREFIX."\": that prefix is reserved for bundle participant slots.";
        }

        return null;
    }

    private static function validateFormMetadataConstraints(
        Validator $validator,
        Request $request,
        ?Form $form,
        ?string $eventId,
    ): void {
        $metadata = $validator->getData()['metadata'] ?? $request->input('metadata', []);
        if (! is_array($metadata)) {
            return;
        }

        $purpose = $metadata['purpose'] ?? null;
        $mode = $metadata['registration_mode'] ?? null;
        $requiresFormId = $metadata['requires_form_id'] ?? null;

        if ($purpose === FormPurpose::Other->value) {
            if (is_string($mode) && in_array($mode, ['team', 'bundle'], true)) {
                $validator->errors()->add(
                    'metadata.registration_mode',
                    'Non-registration forms cannot use team or bundle registration modes.'
                );
            }
        }

        if (! is_string($requiresFormId) || $requiresFormId === '') {
            return;
        }

        $resolvedEventId = $eventId
            ?? $form?->event_id
            ?? null;

        if ($form !== null && $requiresFormId === $form->id) {
            $validator->errors()->add(
                'metadata.requires_form_id',
                'A form cannot require itself.'
            );

            return;
        }

        if ($resolvedEventId === null) {
            return;
        }

        $requiredForm = Form::query()
            ->where('id', $requiresFormId)
            ->where('event_id', $resolvedEventId)
            ->first();

        if ($requiredForm === null) {
            $validator->errors()->add(
                'metadata.requires_form_id',
                'The required form must belong to the same event.'
            );

            return;
        }

        // One-level cycle: A requires B and B requires A.
        $requiredRequiresId = $requiredForm->requiresFormId();
        $currentFormId = $form?->id;
        if ($currentFormId !== null && $requiredRequiresId === $currentFormId) {
            $validator->errors()->add(
                'metadata.requires_form_id',
                'Circular form prerequisites are not allowed.'
            );
        }
    }
}
