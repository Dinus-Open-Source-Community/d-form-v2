<?php

namespace App\Services\Registration;

use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Models\FormSession;
use App\Services\Form\FormSessionSchedule;
use App\Support\FormFieldTypeMapping;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Bentuk data bersama untuk export jawaban form: definisi kolom, baris CSV,
 * daftar lampiran, dan ringkasan per pengirim. Dipakai controller CSV dan ZIP
 * agar kedua format tidak bisa drift.
 */
final class FormAnswersExportService
{
    private const ARRAY_SEPARATOR = ' | ';

    public function __construct(
        private readonly FormAnswerFileStorage $files,
        private readonly BundleGuestDisplayNameResolver $displayNames,
        private readonly FormAnswerRecipientResolver $recipients,
    ) {
    }

    /**
     * Kolom jawaban yang benar-benar menyimpan data, urut sesuai form.
     *
     * @return list<array{name: string, label: string, input_type: string, option_labels: array<string, string>, matrix_row_id?: string, matrix_row_label?: string}>
     */
    public function fields(Form $form): array
    {
        return $form->formFields()
            ->orderBy('order')
            ->get(['form_id', 'name', 'label', 'input_type', 'metadata'])
            ->filter(fn (FormField $field): bool => ! $this->isDisplayOnly($field))
            ->flatMap(fn (FormField $field): array => $this->exportFields($field))
            ->values()
            ->all();
    }

    /** @return Builder<FormAnswer> */
    public function query(Form $form): Builder
    {
        return FormAnswer::query()
            ->with(['user:id,name,email'])
            ->where('form_id', $form->id)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * @param  list<array{name: string, label: string, input_type: string, option_labels: array<string, string>, matrix_row_id?: string, matrix_row_label?: string}>  $fields
     * @return list<string>
     */
    public function csvHeader(array $fields): array
    {
        return [
            'submission_id',
            'submitted_at',
            'review_status',
            'user_name',
            'user_email',
            'registration_code',
            'registration_role',
            'member_confirmation_status',
            'group_token',
            ...$this->uniqueLabels($fields),
        ];
    }

    /**
     * @param  list<array{name: string, label: string, input_type: string, option_labels: array<string, string>, matrix_row_id?: string, matrix_row_label?: string}>  $fields
     * @return list<string>
     */
    public function csvRow(FormAnswer $answer, array $fields): array
    {
        $answers = is_array($answer->answers) ? $answer->answers : [];

        return [
            (string) $answer->id,
            $answer->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i:s') ?? '',
            $answer->review_status?->value ?? '',
            $answer->user?->name ?? '',
            $answer->user?->email ?? '',
            (string) ($answer->registration_code ?? ''),
            $answer->registration_role?->value ?? '',
            $answer->member_confirmation_status?->value ?? '',
            $answer->group_token ?? '',
            ...array_map(
                fn (array $field): string => $this->csvValue($answer, $field, $this->answerValue($answers, $field)),
                $fields,
            ),
        ];
    }

    /**
     * Nama folder pengirim: nomor urut, nama tampilan, dan email bila ada.
     * Nomor urut menjaga dua peserta bernama sama tetap berada di folder berbeda.
     *
     * @param  list<array{name: string, label: string, input_type: string, option_labels: array<string, string>, matrix_row_id?: string, matrix_row_label?: string}>  $fields
     */
    public function folderName(FormAnswer $answer, int $index, array $fields): string
    {
        $userName = $answer->user?->name;
        $name = is_string($userName) && trim($userName) !== ''
            ? trim($userName)
            : ($this->preferredAnswerName($answer, $fields) ?? $this->displayNames->resolve($answer));
        $email = $this->recipients->email($answer);
        $raw = sprintf('%03d - %s', $index + 1, $email === null ? $name : $name.' - '.$email);

        return $this->sanitizeZipSegment($raw, 'participant-'.($index + 1));
    }

    /** Nama file di dalam folder; ekstensi dipertahankan bila memungkinkan. */
    public function fileName(string $path): string
    {
        $base = basename($path);

        return $this->sanitizeZipSegment($base, 'file');
    }

    /**
     * Lampiran yang benar-benar ada di disk untuk satu jawaban.
     *
     * @param  list<array{name: string, label: string, input_type: string, option_labels: array<string, string>, matrix_row_id?: string, matrix_row_label?: string}>  $fields
     * @return list<array{field: string, label: string, disk: string, path: string, filename: string}>
     */
    public function fileEntries(FormAnswer $answer, array $fields): array
    {
        $answers = is_array($answer->answers) ? $answer->answers : [];
        $entries = [];

        foreach ($fields as $field) {
            if ($field['input_type'] !== 'fileUpload') {
                continue;
            }

            $value = $answers[$field['name']] ?? null;
            $paths = is_array($value) ? $value : [$value];

            foreach ($paths as $path) {
                if (! is_string($path) || $path === '') {
                    continue;
                }

                $located = $this->files->locate($answer, $field['name'], basename($path));
                if ($located === null) {
                    continue;
                }

                $entries[] = [
                    'field' => $field['name'],
                    'label' => $field['label'],
                    'disk' => $located['disk'],
                    'path' => $located['path'],
                    'filename' => $this->fileName($located['path']),
                ];
            }
        }

        return $entries;
    }

    /**
     * Guest tidak punya kolom nama; pakai field yang labelnya mengandung
     * "nama"/"name" agar folder tidak jatuh ke nilai pertama yang kebetulan
     * tersimpan lebih dulu (MySQL JSON mengurutkan key).
     *
     * @param  list<array{name: string, label: string, input_type: string, option_labels: array<string, string>, matrix_row_id?: string, matrix_row_label?: string}>  $fields
     */
    private function preferredAnswerName(FormAnswer $answer, array $fields): ?string
    {
        $answers = is_array($answer->answers) ? $answer->answers : [];

        foreach ($fields as $field) {
            if ($field['input_type'] === 'fileUpload' || preg_match('/nama|name/iu', $field['label']) !== 1) {
                continue;
            }

            $value = $answers[$field['name']] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private function isDisplayOnly(FormField $field): bool
    {
        $builderType = FormFieldTypeMapping::builderTypeFromMetadata($field->metadata);

        return FormFieldTypeMapping::isDisplayOnlyBuilderType($builderType);
    }

    /**
     * @param  array{name: string, label: string, input_type: string, option_labels: array<string, string>, matrix_row_id?: string, matrix_row_label?: string}  $field
     */
    private function csvValue(FormAnswer $answer, array $field, mixed $value): string
    {
        if ($field['input_type'] === 'location_picker') {
            return $this->locationPickerValue($value);
        }

        if ($field['input_type'] === 'matrix') {
            if (! is_string($value) || $value === '') {
                return '';
            }

            $columnLabel = $field['option_labels'][$value] ?? $value;
            $rowLabel = $field['matrix_row_label'] ?? '';

            return $rowLabel.': '.$columnLabel;
        }

        if ($field['input_type'] === 'fileUpload') {
            $paths = is_array($value) ? $value : [$value];
            $urls = [];

            foreach ($paths as $path) {
                if (! is_string($path) || $path === '') {
                    continue;
                }

                $located = $this->files->locate($answer, $field['name'], basename($path));
                if ($located === null) {
                    continue;
                }

                $urls[] = $this->files->temporaryUrl($answer, $field['name'], basename($located['path']));
            }

            return implode(self::ARRAY_SEPARATOR, $urls);
        }

        if ($field['option_labels'] !== []) {
            if ((is_string($value) || is_int($value)) && array_key_exists((string) $value, $field['option_labels'])) {
                return $field['option_labels'][(string) $value];
            }

            if (is_array($value)) {
                return implode(
                    self::ARRAY_SEPARATOR,
                    array_map(
                        static fn (mixed $item): string => is_string($item)
                            ? ($field['option_labels'][$item] ?? $item)
                            : (string) $item,
                        $value,
                    ),
                );
            }
        }

        return $this->plainValue($value);
    }

    /**
     * Expand a matrix field into one export column for each configured row.
     *
     * @return list<array{name: string, label: string, input_type: string, option_labels: array<string, string>, matrix_row_id?: string, matrix_row_label?: string}>
     */
    private function exportFields(FormField $field): array
    {
        $builderType = FormFieldTypeMapping::builderTypeFromMetadata($field->metadata);
        if ($builderType === 'location_picker') {
            return [[
                'name' => (string) $field->name,
                'label' => (string) $field->label,
                'input_type' => 'location_picker',
                'option_labels' => [],
            ]];
        }

        if ($builderType !== 'matrix') {
            return [[
                'name' => (string) $field->name,
                'label' => (string) $field->label,
                'input_type' => (string) $field->input_type,
                'option_labels' => $this->answerLabels($field),
            ]];
        }

        $metadata = $field->metadata instanceof Collection
            ? $field->metadata->all()
            : (is_array($field->metadata) ? $field->metadata : []);
        $rows = $metadata['rows'] ?? null;
        $columns = $metadata['columns'] ?? null;
        if (! is_array($rows) || ! array_is_list($rows) || ! is_array($columns) || ! array_is_list($columns)) {
            return [];
        }

        $columnLabels = [];
        foreach ($columns as $column) {
            if (
                is_array($column)
                && is_string($column['id'] ?? null)
                && is_string($column['label'] ?? null)
            ) {
                $columnLabels[$column['id']] = trim($column['label']);
            }
        }

        $exportFields = [];
        foreach ($rows as $row) {
            if (
                ! is_array($row)
                || ! is_string($row['id'] ?? null)
                || ! is_string($row['label'] ?? null)
            ) {
                continue;
            }

            $rowLabel = trim($row['label']);
            $exportFields[] = [
                'name' => (string) $field->name,
                'label' => (string) $field->label.' - '.$rowLabel,
                'input_type' => 'matrix',
                'option_labels' => $columnLabels,
                'matrix_row_id' => $row['id'],
                'matrix_row_label' => $rowLabel,
            ];
        }

        return $exportFields;
    }

    /** Render a structured location answer as label followed by its coordinates. */
    private function locationPickerValue(mixed $value): string
    {
        if (
            ! is_array($value)
            || ! is_numeric($value['lat'] ?? null)
            || ! is_numeric($value['lng'] ?? null)
            || ! is_string($value['label'] ?? null)
            || trim($value['label']) === ''
        ) {
            return '';
        }

        return trim($value['label']).' ('.$value['lat'].', '.$value['lng'].')';
    }

    /** Read a regular field value or one row's matrix selection for CSV output. */
    /**
     * @param  array<string, mixed>  $answers
     * @param  array{name: string, label: string, input_type: string, option_labels: array<string, string>, matrix_row_id?: string, matrix_row_label?: string}  $field
     */
    private function answerValue(array $answers, array $field): mixed
    {
        if ($field['input_type'] !== 'matrix') {
            return $answers[$field['name']] ?? null;
        }

        $matrixAnswer = $answers[$field['name']] ?? null;
        if (! is_array($matrixAnswer) || ! isset($field['matrix_row_id'])) {
            return null;
        }

        return $matrixAnswer[$field['matrix_row_id']] ?? null;
    }

    /** Resolve metadata labels used to display a selected answer in exports. */
    private function answerLabels(FormField $field): array
    {
        $builderType = FormFieldTypeMapping::builderTypeFromMetadata($field->metadata);
        if ($builderType === 'scale') {
            return $this->scaleAnswerLabels($field);
        }

        if ($builderType === 'choice_cards') {
            return $this->choiceCardAnswerLabels($field);
        }

        if ($builderType === 'slot_picker') {
            return FormSession::query()
                ->where('form_id', $field->form_id)
                ->get(['id', 'session_date', 'label'])
                ->mapWithKeys(static fn (FormSession $session): array => [
                    (string) $session->id => FormSessionSchedule::displayLabel($session),
                ])
                ->all();
        }

        return $this->searchableOptionLabels($field);
    }

    /**
     * Map card option IDs to their labels for human-readable exports.
     *
     * @return array<string, string>
     */
    private function choiceCardAnswerLabels(FormField $field): array
    {
        $metadata = $field->metadata instanceof Collection
            ? $field->metadata->all()
            : (is_array($field->metadata) ? $field->metadata : []);
        $options = $metadata['options'] ?? null;
        if (! is_array($options)) {
            return [];
        }

        $labels = [];
        foreach ($options as $option) {
            if (
                is_array($option)
                && is_string($option['id'] ?? null)
                && is_string($option['label'] ?? null)
                && trim($option['id']) !== ''
                && trim($option['label']) !== ''
            ) {
                $labels[$option['id']] = trim($option['label']);
            }
        }

        return $labels;
    }

    /**
     * Map labeled scale endpoints and an integer midpoint to export-ready values.
     *
     * @return array<string, string>
     */
    private function scaleAnswerLabels(FormField $field): array
    {
        $metadata = $field->metadata;
        if ($metadata instanceof Collection) {
            $metadata = $metadata->all();
        }

        if (! is_array($metadata)) {
            return [];
        }

        $minimum = filter_var($metadata['scaleMin'] ?? null, FILTER_VALIDATE_INT);
        $maximum = filter_var($metadata['scaleMax'] ?? null, FILTER_VALIDATE_INT);
        if ($minimum === false || $maximum === false || $minimum >= $maximum || $maximum - $minimum > 4) {
            return [];
        }

        $answerLabels = [];
        foreach ([
            $minimum => $metadata['minLabel'] ?? null,
            $maximum => $metadata['maxLabel'] ?? null,
        ] as $value => $label) {
            if (is_string($label) && trim($label) !== '') {
                $answerLabels[(string) $value] = $value.' - '.trim($label);
            }
        }

        if (($maximum - $minimum) % 2 === 0) {
            $midpoint = $minimum + intdiv($maximum - $minimum, 2);
            $middleLabel = $metadata['middleLabel'] ?? null;

            if (is_string($middleLabel) && trim($middleLabel) !== '') {
                $answerLabels[(string) $midpoint] = $midpoint.' - '.trim($middleLabel);
            }
        }

        return $answerLabels;
    }

    /**
     * Maps searchable option IDs to their labels for human-readable exports.
     *
     * @return array<string, string>
     */
    private function searchableOptionLabels(FormField $field): array
    {
        $metadata = $field->metadata;
        if (! $metadata instanceof Collection || ! filter_var($metadata->get('searchable'), FILTER_VALIDATE_BOOLEAN)) {
            return [];
        }

        $optionChoices = $metadata->get('optionChoices');
        if (! is_array($optionChoices)) {
            return [];
        }

        $labels = [];
        foreach ($optionChoices as $optionChoice) {
            if (
                ! is_array($optionChoice)
                || ! is_string($optionChoice['id'] ?? null)
                || ! is_string($optionChoice['label'] ?? null)
            ) {
                continue;
            }

            $optionId = trim($optionChoice['id']);
            $optionLabel = trim($optionChoice['label']);
            if ($optionId !== '' && $optionLabel !== '') {
                $labels[$optionId] = $optionLabel;
            }
        }

        return $labels;
    }

    private function plainValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (is_array($value)) {
            return implode(
                self::ARRAY_SEPARATOR,
                array_map(static fn (mixed $item): string => (string) $item, $value),
            );
        }

        return (string) $value;
    }

    /**
     * @param  list<array{name: string, label: string, input_type: string, option_labels: array<string, string>, matrix_row_id?: string, matrix_row_label?: string}>  $fields
     * @return list<string>
     */
    private function uniqueLabels(array $fields): array
    {
        $seen = [];
        $labels = [];

        foreach ($fields as $field) {
            $label = $field['label'] === '' ? $field['name'] : $field['label'];
            $count = ($seen[$label] ?? 0) + 1;
            $seen[$label] = $count;
            $labels[] = $count === 1 ? $label : $label.' ('.$count.')';
        }

        return $labels;
    }

    private function sanitizeZipSegment(string $value, string $fallback): string
    {
        $cleaned = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        $cleaned = trim((string) preg_replace('/\s+/u', ' ', $cleaned));

        if ($cleaned === '' || $cleaned === '.' || $cleaned === '..') {
            return $fallback;
        }

        return mb_substr($cleaned, 0, 120);
    }
}
