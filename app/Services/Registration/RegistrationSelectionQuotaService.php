<?php

namespace App\Services\Registration;

use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Models\FormSession;
use App\Services\Form\FormSessionSchedule;
use App\Support\FormFieldTypeMapping;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class RegistrationSelectionQuotaService
{
    public function __construct(private readonly FormSessionSchedule $formSessionSchedule)
    {
    }

    /**
     * Verify participant selections while serializing updates on the parent form row.
     * Call from the transaction that persists the answers.
     *
     * @param  list<array<string, mixed>>  $participantAnswers
     */
    public function assertCanReserve(Form $form, array $participantAnswers, ?string $excludeAnswerId = null): void
    {
        Form::query()->whereKey($form->id)->lockForUpdate()->firstOrFail();

        $this->assertChoiceCardQuota($form, $participantAnswers, $excludeAnswerId);
        $this->assertSlotPickerQuota($form, $participantAnswers, $excludeAnswerId);
    }

    /**
     * Add current availability to choice cards and session-backed select fields.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    public function addAvailability(Form $form, array $fields): array
    {
        $hasChoiceCards = false;
        $hasSlotPicker = false;
        foreach ($fields as $field) {
            $metadata = $field['metadata'] ?? null;
            if (! is_array($metadata)) {
                continue;
            }

            $builderType = FormFieldTypeMapping::builderTypeFromMetadata($metadata);
            $hasChoiceCards = $hasChoiceCards || $builderType === 'choice_cards';
            $hasSlotPicker = $hasSlotPicker || $builderType === 'slot_picker';
        }

        if ($hasChoiceCards) {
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
        }

        return $this->addSlotPickerAvailability($form, $fields, $hasSlotPicker);
    }

    /** Prevent deleting a session while an active registration still reserves it. */
    public function hasSessionReservations(FormSession $session): bool
    {
        foreach ($this->slotPickerFields($session->form_id) as $field) {
            if (FormAnswer::query()
                ->where('form_id', $session->form_id)
                ->excludeRejectedSubmissions()
                ->where("answers->{$field->name}", $session->id)
                ->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $participantAnswers
     */
    private function assertChoiceCardQuota(Form $form, array $participantAnswers, ?string $excludeAnswerId): void
    {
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
     * @param  list<array<string, mixed>>  $participantAnswers
     */
    private function assertSlotPickerQuota(Form $form, array $participantAnswers, ?string $excludeAnswerId): void
    {
        $eventQuota = $this->eventQuota($form);

        foreach ($this->slotPickerFields($form->id) as $field) {
            $requested = [];
            foreach ($participantAnswers as $answers) {
                $sessionId = $answers[$field->name] ?? null;
                if (is_string($sessionId) && $sessionId !== '') {
                    $requested[$sessionId] = ($requested[$sessionId] ?? 0) + 1;
                }
            }

            if ($requested === []) {
                continue;
            }

            $sessions = FormSession::query()
                ->where('form_id', $form->id)
                ->whereIn('id', array_keys($requested))
                ->lockForUpdate()
                ->get(['id', 'session_date'])
                ->keyBy('id');

            if ($sessions->count() !== count($requested)) {
                throw new ConflictHttpException(__('This session is no longer available.'));
            }

            foreach ($sessions as $session) {
                if ($session->session_date->toDateString() < now()->toDateString()) {
                    throw new ConflictHttpException(__('This session is no longer available.'));
                }
            }

            if ($eventQuota === null) {
                continue;
            }

            $usedBySession = $this->activeReservationCounts(
                $form,
                $field->name,
                array_keys($requested),
                $excludeAnswerId,
            );

            foreach ($requested as $sessionId => $requestedSeats) {
                if (($usedBySession[$sessionId] ?? 0) + $requestedSeats > $eventQuota) {
                    throw new ConflictHttpException(__('This session is no longer available.'));
                }
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    private function addSlotPickerAvailability(Form $form, array $fields, bool $hasSlotPicker): array
    {
        if (! $hasSlotPicker) {
            return $fields;
        }

        $sessions = $this->formSessionSchedule->selectableFor($form);
        $sessionIds = $sessions->map(static fn (FormSession $session): string => (string) $session->id)->all();
        $quota = $this->eventQuota($form);

        foreach ($fields as &$field) {
            $metadata = $field['metadata'] ?? null;
            if (! is_array($metadata) || FormFieldTypeMapping::builderTypeFromMetadata($metadata) !== 'slot_picker') {
                continue;
            }

            $name = $field['name'] ?? null;
            if (! is_string($name)) {
                continue;
            }

            $usedBySession = $quota === null
                ? []
                : $this->activeReservationCounts($form, $name, $sessionIds);

            $field['metadata']['options'] = $sessions
                ->map(static function (FormSession $session) use ($quota, $usedBySession): array {
                    $sessionId = (string) $session->id;

                    return [
                        'id' => $sessionId,
                        'label' => FormSessionSchedule::displayLabel($session),
                        'session_date' => $session->session_date->toDateString(),
                        'available' => $quota === null || ($usedBySession[$sessionId] ?? 0) < $quota,
                    ];
                })
                ->values()
                ->all();
        }
        unset($field);

        return $fields;
    }

    private function eventQuota(Form $form): ?int
    {
        if ($form->event_id === null) {
            return null;
        }

        $quota = $form->event()->value('quota');

        return $quota === null ? null : (int) $quota;
    }

    /**
     * Count active bookings grouped by selected option/session in one query.
     *
     * @param  list<string>|null  $selectionIds
     * @return array<string, int>
     */
    private function activeReservationCounts(
        Form $form,
        string $fieldName,
        ?array $selectionIds = null,
        ?string $excludeAnswerId = null,
    ): array {
        if ($selectionIds === []) {
            return [];
        }

        $query = FormAnswer::query()
            ->where('form_id', $form->id)
            ->excludeRejectedSubmissions()
            ->whereNotNull("answers->{$fieldName}")
            ->when(
                $selectionIds !== null,
                static fn ($query) => $query->whereIn("answers->{$fieldName}", $selectionIds),
            )
            ->when(
                $excludeAnswerId !== null,
                static fn ($query) => $query->where('id', '!=', $excludeAnswerId),
            );

        return $query
            ->select("answers->{$fieldName} as selection_id")
            ->selectRaw('COUNT(*) as reservation_count')
            ->groupBy("answers->{$fieldName}")
            ->get()
            ->mapWithKeys(static fn (FormAnswer $answer): array => [
                (string) $answer->getAttribute('selection_id') => (int) $answer->getAttribute('reservation_count'),
            ])
            ->all();
    }

    /** @return Collection<int, FormField> */
    private function slotPickerFields(string $formId): Collection
    {
        return FormField::query()
            ->where('form_id', $formId)
            ->where('input_type', 'selectInput')
            ->get(['name', 'metadata'])
            ->filter(
                static fn (FormField $field): bool => FormFieldTypeMapping::builderTypeFromMetadata($field->metadata) === 'slot_picker'
            );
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
