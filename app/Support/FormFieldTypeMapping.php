<?php

namespace App\Support;

use App\Models\FormField;

/** API / kontrak memakai `select`; kolom DB `form_fields.input_type` memakai `selectInput`. */
final class FormFieldTypeMapping
{
    public const API_TYPES = ['input', 'select', 'textarea', 'datePicker', 'fileUpload', 'radio', 'checkbox'];

    /**
     * Backend builder type registry. The shared contract fixture verifies this
     * mapping against the frontend registry without changing the API type list.
     *
     * @var array<string, string>
     */
    public const BUILDER_TYPE_API_TYPES = [
        'short_text' => 'input',
        'long_text' => 'textarea',
        'email' => 'input',
        'phone' => 'input',
        'number' => 'input',
        'nik' => 'input',
        'nim' => 'input',
        'postal_code' => 'input',
        'time' => 'input',
        'dropdown' => 'select',
        'checkbox' => 'checkbox',
        'radio' => 'radio',
        'image_upload' => 'fileUpload',
        'file_upload' => 'fileUpload',
        'date' => 'datePicker',
        'rating' => 'input',
        'heading' => 'input',
        'price' => 'input',
        'paragraph' => 'textarea',
        'divider' => 'input',
        'banner' => 'fileUpload',
        'confirmation' => 'input',
        'image' => 'input',
        'url' => 'input',
        'address' => 'input',
        'yes_no' => 'input',
        'consent' => 'checkbox',
        'scale' => 'input',
        'matrix' => 'checkbox',
        'choice_cards' => 'radio',
        'slot_picker' => 'select',
        'location_picker' => 'input',
    ];

    /** @var list<string> */
    public const DISPLAY_ONLY_BUILDER_TYPES = ['heading', 'price', 'paragraph', 'divider', 'banner', 'image'];

    /** @return list<string> */
    public static function builderTypes(): array
    {
        return array_keys(self::BUILDER_TYPE_API_TYPES);
    }

    /**
     * Read a builder type from field metadata in either its model or array form.
     */
    public static function builderTypeFromMetadata(mixed $metadata): ?string
    {
        if ($metadata instanceof \Illuminate\Support\Collection) {
            $metadata = $metadata->all();
        } elseif (is_object($metadata) && method_exists($metadata, 'toArray')) {
            $metadata = $metadata->toArray();
        }

        if (! is_array($metadata)) {
            return null;
        }

        $builderType = $metadata['builderType'] ?? null;

        return is_string($builderType) ? $builderType : null;
    }

    public static function isDisplayOnlyBuilderType(?string $builderType): bool
    {
        return $builderType !== null && in_array($builderType, self::DISPLAY_ONLY_BUILDER_TYPES, true);
    }

    /** Konten gambar builder TIDAK menambah API type / enum DB baru: simpan sebagai `input` + `metadata.builderType = image` (kolom `form_fields.input_type` tetap tanpa migrasi). */
    public static function toInputType(string $apiType): string
    {
        return match ($apiType) {
            'select' => 'selectInput',
            default => $apiType,
        };
    }

    public static function toApiType(string $inputType): string
    {
        return match ($inputType) {
            'selectInput' => 'select',
            default => $inputType,
        };
    }

    /** Bentuk field untuk Inertia (sama seperti halaman isi formulir): `type` API + metadata lengkap. */
    public static function fieldToInertia(FormField $field): array
    {
        $meta = $field->metadata;
        if ($meta instanceof \Illuminate\Support\Collection) {
            $meta = $meta->all();
        } elseif (is_object($meta) && method_exists($meta, 'toArray')) {
            $meta = $meta->toArray();
        } else {
            $meta = (array) $meta;
        }

        return [
            'id' => $field->id,
            'type' => self::toApiType($field->input_type),
            'label' => $field->label,
            'description' => $field->description,
            'name' => $field->name,
            'order' => $field->order,
            'metadata' => $meta,
            'is_append' => (bool) $field->is_append,
            'is_locked' => (($meta['locked'] ?? false) === true),
        ];
    }
}
