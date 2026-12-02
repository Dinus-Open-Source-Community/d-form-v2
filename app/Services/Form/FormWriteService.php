<?php

namespace App\Services\Form;

use App\Enums\FormPurpose;
use App\Enums\FormStatus;
use App\Models\Form;
use App\Services\Du\DuCourseFieldService;

/**
 * Satu jalur tulis settings/fields/publish/unpublish. Status hanya berubah lewat
 * `publish`/`unpublish`, jadi simpan header tidak pernah menggeser status diam-diam.
 */
final class FormWriteService
{
    public function __construct(
        private readonly FormFieldSnapshotSync $fieldSnapshotSync,
        private readonly DuCourseFieldService $duCourseFields,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveSettings(Form $form, array $data, bool $autosave): Form
    {
        $form->update(
            $autosave
                ? $this->autosaveAttributes($data, $form)
                : $this->headerAttributes($data, $form),
        );

        return $form;
    }

    /**
     * Snapshot penuh field; baris field sistem DU dibuang di luar tujuan D-Kelas sehingga
     * pindah tujuan menghapusnya (soft delete) dan payload basi tidak menghidupkannya lagi.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function saveFields(Form $form, array $rows): void
    {
        $rows = $this->duCourseFields->enforceLockedOptionContent($form, $rows);

        if ($form->purpose() === FormPurpose::DKelas) {
            $this->duCourseFields->ensure($form);
            $rows = $this->duCourseFields->enforceSnapshotIdentity($form, $rows);
        } else {
            $rows = $this->duCourseFields->withoutSystemField($rows);
        }

        $this->fieldSnapshotSync->sync($form->id, $rows);
    }

    public function publish(Form $form): Form
    {
        $form->update(['status' => FormStatus::Published]);

        return $form;
    }

    public function unpublish(Form $form): Form
    {
        $form->update(['status' => FormStatus::Draft]);

        return $form;
    }

    /** Konten sukses kosong tidak disimpan sebagai paragraf kosong. */
    public function normalizeSuccessContent(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || $trimmed === '<p></p>') {
            return null;
        }

        return $raw;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function headerAttributes(array $data, Form $form): array
    {
        return [
            'title' => $data['title'],
            'description' => $data['description'],
            'success_content' => $this->normalizeSuccessContent($data['success_content'] ?? null),
            'closed_at' => $data['closed_at'],
            'visible_for' => $data['visible_for'],
            'banner_url' => $data['banner_url'] ?? null,
            'banner_caption' => $data['banner_caption'] ?? null,
            'metadata' => $this->normalizeMetadata($data['metadata'] ?? null, $form),
        ];
    }

    /**
     * Autosave mengirim hanya bagian yang berubah; kolom NOT NULL tidak ditulis sebagai null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function autosaveAttributes(array $data, Form $form): array
    {
        $attributes = [];

        // ConvertEmptyStringsToNull mengubah '' menjadi null; `title` dan
        // `description` NOT NULL, jadi nilai kosong disimpan sebagai ''.
        foreach (['title', 'description'] as $key) {
            if (array_key_exists($key, $data)) {
                $attributes[$key] = (string) ($data[$key] ?? '');
            }
        }

        if (array_key_exists('closed_at', $data)) {
            $attributes['closed_at'] = $data['closed_at'];
        }

        // `visible_for` juga NOT NULL: null berarti "belum diisi", jangan ditulis.
        if (is_array($data['visible_for'] ?? null) && $data['visible_for'] !== []) {
            $attributes['visible_for'] = $data['visible_for'];
        }

        foreach (['banner_url', 'banner_caption'] as $key) {
            if (array_key_exists($key, $data)) {
                $attributes[$key] = $data[$key];
            }
        }

        if (array_key_exists('success_content', $data)) {
            $attributes['success_content'] = $this->normalizeSuccessContent($data['success_content']);
        }

        if (array_key_exists('metadata', $data)) {
            $attributes['metadata'] = $this->normalizeMetadata($data['metadata'], $form);
        }

        return $attributes;
    }

    /**
     * Terapkan aturan tujuan form pada metadata dari klien.
     *
     * @return array<string, mixed>|null
     */
    public function normalizeMetadata(mixed $metadata, ?Form $form = null): ?array
    {
        if (! is_array($metadata)) {
            return null;
        }

        return FormPurposeRules::apply(
            $metadata,
            $form?->purpose()->value,
            $form !== null && $form->formAnswers()->exists(),
        );
    }
}
