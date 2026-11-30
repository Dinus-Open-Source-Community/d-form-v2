<?php

namespace App\Services\Form;

use App\Enums\EventFormVisibility;
use App\Models\Form;
use App\Models\FormField;
use App\Services\Du\DuCourseFieldService;
use App\Support\FormFieldTypeMapping;
use Illuminate\Support\Collection;

final class FormPayloadSerializer
{
    public function __construct(
        private readonly DuCourseFieldService $duCourseFields,
        private readonly ReferralCodeService $referralCodes,
    ) {
    }

    /**
     * Header form untuk show, draft, dan wizard. Bentuknya identik di ketiga entry.
     *
     * @return array<string, mixed>
     */
    public function form(Form $form): array
    {
        $metadata = $form->metadata;
        if ($metadata === null) {
            $metadata = [];
        } elseif (! is_array($metadata)) {
            $metadata = (array) $metadata;
        }

        return [
            'id' => $form->id,
            'title' => $form->title,
            'description' => $form->description,
            'success_content' => $form->success_content,
            'closed_at' => $form->closed_at?->format('Y-m-d\TH:i'),
            'visible_for' => $form->visible_for
                ? $form->visible_for->map(fn (EventFormVisibility $visibility) => $visibility->value)->values()->all()
                : [],
            'event_id' => $form->event_id,
            'banner_url' => $form->banner_url,
            'banner_caption' => $form->banner_caption,
            'metadata' => $metadata,
            'purpose' => $form->purpose()->value,
            'status' => $form->status->value,
            'is_draft' => $form->isDraft(),
        ];
    }

    /**
     * Pengaturan referral yang sudah tersimpan untuk form draf/published.
     *
     * @return array{enabled: bool, codes: list<array<string, mixed>>}
     */
    public function referral(Form $form): array
    {
        return [
            'enabled' => $form->isReferralActive(),
            'codes' => $this->referralCodes->payloads($form),
        ];
    }

    /**
     * @return list<array{id: string, session_date: string, label: string|null, attendance_count: int}>
     */
    public function sessions(Form $form): array
    {
        return $form->formSessions
            ->map(static fn ($session): array => [
                'id' => $session->id,
                'session_date' => $session->session_date->format('Y-m-d'),
                'label' => $session->label,
                'attendance_count' => (int) ($session->attendances_count ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * Field form dengan bentuk yang sama untuk show, draft, dan wizard. Dekorasi opsi
     * katalog DU hanya terjadi bila pemanggil sudah memuat katalog aktif.
     *
     * @param  Collection<int, \App\Models\DuCourse>|null  $activeCourses
     * @return list<array<string, mixed>>
     */
    public function fields(Form $form, ?Collection $activeCourses = null): array
    {
        return $form->formFields
            ->map(fn (FormField $field): array => $this->field($field, $activeCourses))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, \App\Models\DuCourse>|null  $activeCourses
     * @return array<string, mixed>
     */
    public function field(FormField $field, ?Collection $activeCourses = null): array
    {
        return $this->duCourseFields->applyOptions(
            FormFieldTypeMapping::fieldToInertia($field),
            null,
            $activeCourses,
        );
    }
}
