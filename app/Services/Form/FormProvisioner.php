<?php

namespace App\Services\Form;

use App\Enums\EventFormVisibility;
use App\Enums\FormStatus;
use App\Models\Event;
use App\Models\Form;
use App\Models\User;

/**
 * Default form draf untuk wizard dan `storeDraft`. Satu bentuk form, satu pemilik:
 * status draf, metadata tujuan terisi, publik, tanpa banner, dan `created_by` user
 * yang membuatnya.
 */
final class FormProvisioner
{
    /**
     * @param  array{purpose?: mixed, mode?: mixed, registration_mode?: mixed}  $metadata
     */
    public function provisionDraft(Event $event, User $user, array $metadata): Form
    {
        $initial = FormPurposeRules::prefill(
            $metadata['purpose'] ?? null,
            $metadata['registration_mode'] ?? $metadata['mode'] ?? null,
        );

        return $event->forms()->create([
            'title' => '',
            'description' => '',
            'success_content' => null,
            'closed_at' => null,
            'visible_for' => [EventFormVisibility::Public->value],
            'banner_url' => null,
            'banner_caption' => null,
            'metadata' => FormPurposeRules::apply([
                'purpose' => $initial['purpose'],
                'registration_mode' => $initial['mode'],
            ], null, false),
            'status' => FormStatus::Draft,
            'created_by' => (string) $user->id,
        ]);
    }
}
