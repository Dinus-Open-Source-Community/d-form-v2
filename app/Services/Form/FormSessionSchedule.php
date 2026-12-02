<?php

namespace App\Services\Form;

use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Models\FormSession;
use App\Support\FormFieldTypeMapping;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class FormSessionSchedule
{
    public function todayFor(Form $form): ?FormSession
    {
        return $form->formSessions()
            ->whereDate('session_date', now()->toDateString())
            ->first();
    }

    /** @return array<int, string> */
    public function datesFor(Form $form): array
    {
        return $form->formSessions()
            ->orderBy('session_date')
            ->pluck('session_date')
            ->map(static fn (string $date): string => Carbon::parse($date)->toDateString())
            ->all();
    }

    public function totalFor(Form $form): int
    {
        return $form->formSessions()->count();
    }

    /** @return Collection<int, FormSession> */
    public function selectableFor(Form $form): Collection
    {
        return $form->formSessions()
            ->where('session_date', '>=', now()->toDateString())
            ->orderBy('session_date')
            ->orderBy('id')
            ->get();
    }

    /** Resolve the selected slot-picker session stored on a registration answer. */
    public function selectedForAnswer(FormAnswer $answer): ?FormSession
    {
        $field = $answer->form->formFields()
            ->where('input_type', 'selectInput')
            ->orderBy('order')
            ->get(['name', 'metadata'])
            ->first(
                static fn (FormField $candidate): bool => FormFieldTypeMapping::builderTypeFromMetadata($candidate->metadata) === 'slot_picker'
            );

        if ($field === null) {
            return null;
        }

        $answers = is_array($answer->answers) ? $answer->answers : [];
        $sessionId = $answers[$field->name] ?? null;
        if (! is_string($sessionId) || $sessionId === '') {
            return null;
        }

        return FormSession::query()
            ->where('form_id', $answer->form_id)
            ->whereKey($sessionId)
            ->first();
    }

    /** Format a session consistently in answer summaries and exports. */
    public static function displayLabel(FormSession $session): string
    {
        $date = $session->session_date->toDateString();
        $label = trim((string) $session->label);

        return $label === '' ? $date : $date.' - '.$label;
    }
}
