<?php

namespace App\Services\Registration;

use App\Models\FormAnswer;
use App\Models\FormField;
use App\Models\FormSession;
use App\Services\Form\FormSessionSchedule;
use App\Support\FormFieldTypeMapping;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

final class RegistrationAnswersSummarizer
{
    private const ARRAY_VALUE_SEPARATOR = ', ';
    private const FILE_VALUE_SEPARATOR = '; ';

    /** Memoize field definitions per form so one export reads each form once.
     * @var array<string, Collection<int, FormField>>
     */
    private array $fieldsByForm = [];

    /** @var array<string, array<string, string>> */
    private array $slotPickerLabelsByForm = [];

    public function __construct(private readonly FormAnswerFileStorage $files)
    {
    }

    /** Portal summaries use authenticated file routes.
     * @return array<string, string>
     */
    public function summarizeForPortal(FormAnswer $submission): array
    {
        return $this->buildSummary($submission, temporaryFileUrls: false);
    }

    /** Email and CSV summaries use temporary signed URLs for guest recipients.
     * @return array<string, string>
     */
    public function summarize(FormAnswer $submission): array
    {
        return $this->buildSummary($submission, temporaryFileUrls: true);
    }

    /**
     *
     * @return array<string, string>
     *
     */
    private function buildSummary(FormAnswer $submission, bool $temporaryFileUrls): array
    {
        $answers = is_array($submission->answers) ? $submission->answers : [];

        $fields = $this->fieldsFor((string) $submission->form_id);

        $lines = [];
        foreach ($fields as $field) {
            if (! array_key_exists($field->name, $answers)) {
                continue;
            }
            $value = $answers[$field->name];

            if ($field->input_type === 'fileUpload') {
                $lines[$field->label] = $this->fileFieldSummary(
                    $submission,
                    $field->name,
                    $value,
                    $temporaryFileUrls,
                );

                continue;
            }

            if (FormFieldTypeMapping::builderTypeFromMetadata($field->metadata) === 'choice_cards') {
                $lines[$field->label] = $this->choiceCardLabel($field, $value);

                continue;
            }

            if (FormFieldTypeMapping::builderTypeFromMetadata($field->metadata) === 'slot_picker') {
                $lines[$field->label] = $this->slotPickerLabel($field, $value);

                continue;
            }

            if (FormFieldTypeMapping::builderTypeFromMetadata($field->metadata) === 'location_picker') {
                $lines[$field->label] = $this->locationPickerLabel($value);

                continue;
            }

            if (is_array($value)) {
                $lines[$field->label] = implode(self::ARRAY_VALUE_SEPARATOR, array_map(fn (mixed $v): string => (string) $v, $value));

                continue;
            }

            if ($value === null || $value === '') {
                $lines[$field->label] = '—';
            } else {
                $lines[$field->label] = (string) $value;
            }
        }

        return $lines;
    }

    private function choiceCardLabel(FormField $field, mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            return '—';
        }

        $metadata = $field->metadata instanceof SupportCollection
            ? $field->metadata->all()
            : (is_array($field->metadata) ? $field->metadata : []);
        $options = $metadata['options'] ?? null;
        if (! is_array($options)) {
            return $value;
        }

        foreach ($options as $option) {
            if (
                is_array($option)
                && ($option['id'] ?? null) === $value
                && is_string($option['label'] ?? null)
            ) {
                return trim($option['label']);
            }
        }

        return $value;
    }

    private function slotPickerLabel(FormField $field, mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            return '—';
        }

        $labels = $this->slotPickerLabelsByForm[$field->form_id] ??= FormSession::query()
            ->where('form_id', $field->form_id)
            ->get(['id', 'session_date', 'label'])
            ->mapWithKeys(static fn (FormSession $session): array => [
                (string) $session->id => FormSessionSchedule::displayLabel($session),
            ])
            ->all();

        return $labels[$value] ?? '—';
    }

    private function locationPickerLabel(mixed $value): string
    {
        if (
            ! is_array($value)
            || ! is_numeric($value['lat'] ?? null)
            || ! is_numeric($value['lng'] ?? null)
            || ! is_string($value['label'] ?? null)
            || trim($value['label']) === ''
        ) {
            return '—';
        }

        return trim($value['label']).' ('.$value['lat'].', '.$value['lng'].')';
    }

    /**
     *
     * Field definitions are immutable for the lifetime of one summarizer
     * instance, so they are memoized per `form_id`.
     *
     * @return Collection<int, FormField>
     *
     */
    private function fieldsFor(string $formId): Collection
    {
        return $this->fieldsByForm[$formId] ??= FormField::query()
            ->where('form_id', $formId)
            ->orderBy('order')
            ->get(['form_id', 'name', 'label', 'input_type', 'metadata']);
    }

    private function fileFieldSummary(
        FormAnswer $submission,
        string $field,
        mixed $value,
        bool $temporary,
    ): string {
        $hasValue = is_array($value)
            ? $value !== []
            : is_string($value) && $value !== '';
        if (! $hasValue) {
            return '—';
        }

        try {
            $serialized = $temporary
                ? $this->files->temporaryAnswerUrls($submission, [$field => $value], [$field])
                : $this->files->answerUrls($submission, [$field => $value], [$field]);
            $urls = $serialized[$field] ?? null;
            $values = is_array($urls) ? $urls : [$urls];
            $urls = array_values(array_filter($values, 'is_string'));

            return $urls === [] ? __('File uploaded') : implode(self::FILE_VALUE_SEPARATOR, $urls);
        } catch (\Throwable) {
            return __('File uploaded');
        }
    }
}
