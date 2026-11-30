<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SanitizesRichHtmlInput;
use App\Models\Event;
use App\Support\FormFieldsRequestValidation;
use App\Support\Forms\FormHeaderRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreEventFormRequest extends FormRequest
{
    use SanitizesRichHtmlInput;

    public function authorize(): bool
    {
        $user = $this->user();
        if (!$user) {
            return false;
        }
        $eventParam = $this->route('event');
        $event = $eventParam instanceof Event
            ? $eventParam
            : Event::query()->find($eventParam);

        return $event && $user->can('update', $event);
    }

    /**
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     *
     */
    public function rules(): array
    {
        return array_merge(
            FormHeaderRules::rules(partial: false),
            FormFieldsRequestValidation::formMetadataRules(),
            FormFieldsRequestValidation::nestedFieldRules(),
        );
    }

    /**
     *
     *
     * @return array<string, string>
     *
     */
    public function messages(): array
    {
        return FormHeaderRules::messages();
    }

    public function withValidator(Validator $validator): void
    {
        $eventParam = $this->route('event');
        $event = $eventParam instanceof Event
            ? $eventParam
            : Event::query()->find($eventParam);

        FormFieldsRequestValidation::afterForFields(
            $validator,
            $this,
            null,
            $event?->id,
        );
    }

    protected function prepareForValidation(): void
    {
        $this->mergeSanitizedHtml(['success_content']);
        $this->mergeSanitizedFormFieldHtml();
    }
}
