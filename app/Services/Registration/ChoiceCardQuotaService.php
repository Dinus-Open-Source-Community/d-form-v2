<?php

namespace App\Services\Registration;

use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Support\FormFieldTypeMapping;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ChoiceCardQuotaService
{
    /**
     * Verify participant selections against card quotas while serializing updates
     * on the parent form row. Call from the transaction that persists the answers.
     *
     * @param  list<array<string, mixed>>  $participantAnswers
     */
    public function assertCanReserve(Form $form, array $participantAnswers, ?string $excludeAnswerId = null): void
    {
        Form::query()->whereKey($form->id)->lockForUpdate()->firstOrFail();

        foreach ($this->quotaOptions($form) as $fieldName => $options) {
            $requested = [];
            foreach ($participantAnswers as $answers) {
                $optionId = $answers[$fieldName] ?? null;
                if (is_string($optionId) && isset($options[$optionId])) {
                    $requested[$optionId] = ($requested[$optionId] ?? 0) + 1;
                }
            }

            foreach ($requested as $optionId => $requestedSeats) {
                $quota = $options[$optionId];
                $usedSeats = FormAnswer::query()
                    ->where('form_id', $form->id)
                    ->excludeRejectedSubmissions()
                    ->where("answers->{$fieldName}", $optionId)
                    ->when(
                        $excludeAnswerId !== null,
                        static fn ($query) => $query->where('id', '!=', $excludeAnswerId),
                    )
                    ->count();

                if ($usedSeats + $requestedSeats > $quota) {
                    throw new ConflictHttpException(__('This choice is no longer available.'));
                }
            }
        }
    }

    /**
     * Add the current availability flag to choice card options in a fill payload.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    public function addAvailability(Form $form, array $fields): array
    {
        $hasChoiceCards = false;
        foreach ($fields as $field) {
            $metadata = $field['metadata'] ?? null;
            if (is_array($metadata) && FormFieldTypeMapping::builderTypeFromMetadata($metadata) === 'choice_cards') {
                $hasChoiceCards = true;
                break;
            }
        }

        if (! $hasChoiceCards) {
            return $fields;
        }

        $quotasByField = $this->quotaOptions($form);
        $availableByField = [];

        foreach ($quotasByField as $fieldName => $options) {
            foreach ($options as $optionId => $quota) {
                $usedSeats = FormAnswer::query()
                    ->where('form_id', $form->id)
                    ->excludeRejectedSubmissions()
                    ->where("answers->{$fieldName}", $optionId)
                    ->count();
                $availableByField[$fieldName][$optionId] = $usedSeats < $quota;
            }
        }

        foreach ($fields as &$field) {
            $metadata = $field['metadata'] ?? null;
            if (! is_array($metadata) || FormFieldTypeMapping::builderTypeFromMetadata($metadata) !== 'choice_cards') {
                continue;
            }

            $name = $field['name'] ?? null;
            $options = $metadata['options'] ?? null;
            if (! is_string($name) || ! is_array($options)) {
                continue;
            }

            foreach ($options as &$option) {
                if (! is_array($option)) {
                    continue;
                }

                $optionId = $option['id'] ?? null;
                $option['available'] = ! is_string($optionId)
                    || ! isset($quotasByField[$name][$optionId])
                    || ($availableByField[$name][$optionId] ?? false);
            }
            unset($option);
            $field['metadata']['options'] = $options;
        }
        unset($field);

        return $fields;
    }

    /**
     * @return array<string, array<string, int>>
     */
    private function quotaOptions(Form $form): array
    {
        $quotaOptions = [];
        $fields = FormField::query()
            ->where('form_id', $form->id)
            ->where('input_type', 'radio')
            ->lockForUpdate()
            ->get(['name', 'metadata']);

        foreach ($fields as $field) {
            $metadata = $field->metadata?->toArray() ?? [];
            if (FormFieldTypeMapping::builderTypeFromMetadata($metadata) !== 'choice_cards') {
                continue;
            }

            $options = $metadata['options'] ?? null;
            if (! is_array($options)) {
                continue;
            }

            foreach ($options as $option) {
                if (! is_array($option) || ! is_string($option['id'] ?? null)) {
                    continue;
                }

                $quota = filter_var($option['quota'] ?? null, FILTER_VALIDATE_INT);
                if ($quota !== false && $quota >= 0) {
                    $quotaOptions[$field->name][$option['id']] = $quota;
                }
            }
        }

        return $quotaOptions;
    }
}
