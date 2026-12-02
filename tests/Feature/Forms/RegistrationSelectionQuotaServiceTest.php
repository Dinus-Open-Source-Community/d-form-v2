<?php

namespace Tests\Feature\Forms;

use App\Enums\EventFormVisibility;
use App\Enums\EventStatus;
use App\Enums\FormAnswerReviewStatus;
use App\Enums\MemberConfirmationStatus;
use App\Enums\RegistrationRole;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Models\FormSession;
use App\Services\Registration\RegistrationSelectionQuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class RegistrationSelectionQuotaServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_rejection_releases_choice_and_session_reservations_idempotently(): void
    {
        [$form, $selection, $fields] = $this->formWithMeteredSelections();
        $answer = FormAnswer::factory()->create([
            'form_id' => $form->id,
            'answers' => $selection,
            'review_status' => FormAnswerReviewStatus::Pending,
        ]);
        $service = app(RegistrationSelectionQuotaService::class);

        $this->assertReservationConflicts($service, $form, $selection);

        $answer->forceFill(['review_status' => FormAnswerReviewStatus::Rejected])->save();
        $answer->save();

        $this->assertNull($answer->fresh()?->is_active);
        $service->assertCanReserve($form, [$selection]);
        $this->assertEveryOptionAvailable($service, $form, $fields);
    }

    public function test_declining_or_deleting_a_registration_releases_both_reservations(): void
    {
        [$form, $selection] = $this->formWithMeteredSelections();
        $answer = FormAnswer::factory()->create([
            'form_id' => $form->id,
            'answers' => $selection,
            'registration_role' => RegistrationRole::Member,
            'member_confirmation_status' => MemberConfirmationStatus::Pending,
        ]);
        $service = app(RegistrationSelectionQuotaService::class);

        $this->assertReservationConflicts($service, $form, $selection);

        $answer->forceFill([
            'member_confirmation_status' => MemberConfirmationStatus::Rejected,
        ])->save();
        $answer->save();

        $service->assertCanReserve($form, [$selection]);

        $replacement = FormAnswer::factory()->create([
            'form_id' => $form->id,
            'answers' => $selection,
        ]);
        $replacement->delete();
        $replacement->delete();

        $service->assertCanReserve($form, [$selection]);
    }

    public function test_options_without_configured_quotas_remain_available(): void
    {
        [$form, $selection, $fields] = $this->formWithMeteredSelections(choiceQuota: null);
        FormAnswer::factory()->count(3)->create([
            'form_id' => $form->id,
            'answers' => ['choice' => $selection['choice']],
        ]);
        $service = app(RegistrationSelectionQuotaService::class);

        $service->assertCanReserve($form, [['choice' => $selection['choice']]]);
        $this->assertEveryOptionAvailable($service, $form, $fields);
    }

    /**
     * @return array{
     *     0: Form,
     *     1: array{choice: string, session: string},
     *     2: list<array{name: string, metadata: array<string, mixed>}>
     * }
     */
    private function formWithMeteredSelections(int $eventQuota = 1, ?int $choiceQuota = 1): array
    {
        $event = Event::factory()->create([
            'status' => EventStatus::Published,
            'quota' => $eventQuota,
        ]);
        $form = Form::factory()->create([
            'event_id' => $event->id,
            'visible_for' => [EventFormVisibility::Public->value],
        ]);
        $session = FormSession::factory()->create([
            'form_id' => $form->id,
            'session_date' => now()->toDateString(),
            'label' => 'Sesi hari ini',
        ]);
        $choiceMetadata = [
            'builderType' => 'choice_cards',
            'options' => [
                ['id' => 'choice-one', 'label' => 'Pilihan satu', 'quota' => $choiceQuota],
            ],
        ];
        $sessionMetadata = ['builderType' => 'slot_picker'];

        FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'radio',
            'name' => 'choice',
            'metadata' => $choiceMetadata,
        ]);
        FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'selectInput',
            'name' => 'session',
            'metadata' => $sessionMetadata,
        ]);

        return [
            $form,
            ['choice' => 'choice-one', 'session' => (string) $session->id],
            [
                ['name' => 'choice', 'metadata' => $choiceMetadata],
                ['name' => 'session', 'metadata' => $sessionMetadata],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $selection
     */
    private function assertReservationConflicts(
        RegistrationSelectionQuotaService $service,
        Form $form,
        array $selection,
    ): void {
        try {
            $service->assertCanReserve($form, [$selection]);
        } catch (ConflictHttpException $exception) {
            self::assertSame(409, $exception->getStatusCode());

            return;
        }

        self::fail('A fully reserved option must produce an HTTP 409 conflict.');
    }

    /**
     * @param  list<array{name: string, metadata: array<string, mixed>}>  $fields
     */
    private function assertEveryOptionAvailable(
        RegistrationSelectionQuotaService $service,
        Form $form,
        array $fields,
    ): void {
        $availableFields = $service->addAvailability($form, $fields);

        self::assertTrue($availableFields[0]['metadata']['options'][0]['available']);
        self::assertTrue($availableFields[1]['metadata']['options'][0]['available']);
    }
}
