<?php

namespace App\Support\Forms;

use App\Enums\EventFormVisibility;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Satu sumber aturan header form: create wajib lengkap, autosave draf boleh parsial.
 * Pesan identik supaya create, edit, dan wizard menampilkan error yang sama.
 */
final class FormHeaderRules
{
    public const TITLE_MAX = 100;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function rules(bool $partial): array
    {
        $required = $partial ? 'nullable' : 'required';

        return [
            'title' => "{$required}|string|max:" . self::TITLE_MAX,
            'description' => "{$required}|string",
            'success_content' => 'nullable|string',
            'closed_at' => "{$required}|date",
            'visible_for' => "{$required}|array|min:1",
            'visible_for.*' => [Rule::enum(EventFormVisibility::class)],
            'banner_url' => 'nullable|string',
            'banner_caption' => 'nullable|string|max:255',
            'fields' => 'nullable|array',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'title.required' => 'Please enter the form title.',
            'title.string' => 'Form title must be valid text.',
            'title.max' => 'Form title cannot be longer than 100 characters.',
            'description.required' => 'Please enter a description for the form.',
            'description.string' => 'Form description must be valid text.',
            'closed_at.required' => 'Please select when the form closes.',
            'closed_at.date' => 'Form close date must be a valid date.',
            'visible_for.required' => 'Please select who can see this form.',
            'visible_for.array' => 'Form visibility must be a list of options.',
            'visible_for.min' => 'Please select at least one visibility option.',
            'banner_url.string' => 'Banner URL must be valid text.',
            'banner_caption.string' => 'Banner caption must be valid text.',
            'banner_caption.max' => 'Banner caption cannot be longer than 255 characters.',
            'fields.array' => 'Form fields must be a valid list.',
        ];
    }
}
