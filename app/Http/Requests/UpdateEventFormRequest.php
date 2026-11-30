<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ConvertsLegacyDataUrls;
use App\Http\Requests\Concerns\SanitizesRichHtmlInput;
use App\Models\Event;
use App\Models\Form;
use App\Support\FormFieldsRequestValidation;
use App\Support\Forms\FormHeaderRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateEventFormRequest extends FormRequest
{
    use ConvertsLegacyDataUrls;
    use SanitizesRichHtmlInput;

    public function authorize(): bool
    {
        $user = $this->user();
        if (!$user) {
            return false;
        }
        $event = $this->resolvedEvent();
        $form = $this->resolvedForm();
        if (!$event || !$form || $form->event_id !== $event->id) {
            return false;
        }

        return $user->can('update', $event);
    }

    /** Autosave parsial hanya untuk draft: builder menyimpan header yang belum lengkap, jadi field wajib (title/description/closed_at) tidak boleh dipaksakan. */
    public function isDraftAutosave(): bool
    {
        if ($this->boolean('publish') || $this->has('status') || ! $this->boolean('autosave')) {
            return false;
        }

        return $this->resolvedForm()?->isDraft() ?? false;
    }

    /**
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     *
     */
    public function rules(): array
    {
        if ($this->isStatusDraftTransition()) {
            return [
                'status' => ['required', Rule::in(['draft'])],
            ];
        }

        if ($this->isDraftAutosave()) {
            return array_merge(
                FormHeaderRules::rules(partial: true),
                [
                    'autosave' => 'sometimes|boolean',
                    'publish' => 'sometimes|boolean',
                    'status' => ['sometimes', Rule::in(['published'])],
                ],
                FormFieldsRequestValidation::formMetadataRules(requirePurpose: false),
                FormFieldsRequestValidation::nestedFieldRules(),
            );
        }

        return array_merge(
            FormHeaderRules::rules(partial: false),
            [
                // Sama seperti EventService::create/update: `publish` memindahkan status
                // form ke Published hanya setelah seluruh validasi di request ini lolos.
                'publish' => 'sometimes|boolean',
                'status' => ['sometimes', Rule::in(['published'])],
                'autosave' => 'sometimes|boolean',
            ],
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
        $validator->after(function (Validator $current): void {
            if ($this->has('status') && $this->has('publish')) {
                $current->errors()->add('status', 'Status dan publish tidak dapat dikirim bersamaan.');
            }
        });

        $event = $this->resolvedEvent();
        $form = $this->resolvedForm();

        FormFieldsRequestValidation::afterForFields(
            $validator,
            $this,
            $form,
            $event?->id ?? $form?->event_id,
        );
    }

    /** Status draft dapat diturunkan tanpa mengirim ulang header lengkap. */
    public function isStatusDraftTransition(): bool
    {
        return $this->input('status') === 'draft'
            && ! $this->has('publish')
            && ! $this->boolean('autosave');
    }

    private function resolvedEvent(): ?Event
    {
        $eventParam = $this->route('event');

        return $eventParam instanceof Event
            ? $eventParam
            : Event::query()->select(['id', 'created_by'])->find($eventParam);
    }

    private function resolvedForm(): ?Form
    {
        $formParam = $this->route('form');

        return $formParam instanceof Form
            ? $formParam
            : Form::query()->select(['id', 'event_id', 'status'])->find($formParam);
    }

    protected function prepareForValidation(): void
    {
        $this->convertLegacyDataUrlsInRequest();
        $this->mergeSanitizedHtml(['success_content']);
        $this->mergeSanitizedFormFieldHtml();
    }
}
