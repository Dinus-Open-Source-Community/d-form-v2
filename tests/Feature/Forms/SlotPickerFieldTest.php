<?php

namespace Tests\Feature\Forms;

use App\Enums\EventFormVisibility;
use App\Enums\EventStatus;
use App\Enums\FormAnswerReviewStatus;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Models\FormSession;
use App\Models\User;
use App\Services\Registration\FormAnswersExportService;
use App\Services\Registration\RegistrationAnswersSummarizer;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class SlotPickerFieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_builder_accepts_dynamic_slot_picker_and_rejects_manual_or_ambiguous_configuration(): void
    {
        $admin = $this->admin();
        $event = $this->openEvent($admin);
        $form = $this->form($event);

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [$this->fieldPayload()],
            ])
            ->assertOk();

        $field = FormField::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame('selectInput', $field->input_type);
        $this->assertSame('slot_picker', $field->metadata->get('builderType'));
        $this->assertFalse($field->metadata->has('options'));

        $manualOptions = $this->fieldPayload();
        $manualOptions['metadata']['options'] = [
            ['id' => 'manual-session', 'label' => 'Manual'],
        ];

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), ['fields' => [$manualOptions]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.0.metadata.options');

        $wrongType = $this->fieldPayload();
        $wrongType['type'] = 'radio';

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), ['fields' => [$wrongType]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.0.type');

        $duplicateFields = [$this->fieldPayload(), $this->fieldPayload('other_session')];
        $duplicateFields[1]['order'] = 2;

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), ['fields' => $duplicateFields])
            ->assertUnprocessable();

        $appendField = $this->fieldPayload();
        $appendField['is_append'] = true;

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), ['fields' => [$appendField]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.0.is_append');

        $duplicatableField = $this->fieldPayload();
        $duplicatableField['metadata']['duplicatable'] = true;

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), ['fields' => [$duplicatableField]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.0.metadata.duplicatable');
    }

    public function test_fill_payload_lists_only_current_or_future_sessions_with_capacity(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00', 'Asia/Jakarta'));
        $event = $this->openEvent(quota: 1);
        $form = $this->form($event);
        $field = $this->slotPickerField($form);
        $past = $this->createFormSession($form, '2026-12-07', 'Kemarin');
        $today = $this->createFormSession($form, '2026-12-08', 'Pagi');
        $future = $this->createFormSession($form, '2026-12-14', 'Sore');

        FormAnswer::factory()->create([
            'form_id' => $form->id,
            'answers' => [$field->name => $today->id],
        ]);

        $this->actingAs($this->member())
            ->get($this->fillPath($event, $form))
            ->assertInertia(fn ($page) => $page
                ->where('fields.0.metadata.options.0.id', $today->id)
                ->where('fields.0.metadata.options.0.available', false)
                ->where('fields.0.metadata.options.0.session_date', '2026-12-08')
                ->where('fields.0.metadata.options.1.id', $future->id)
                ->where('fields.0.metadata.options.1.available', true)
                ->missing('fields.0.metadata.options.2'));

        $this->assertDatabaseHas('form_sessions', ['id' => $past->id, 'form_id' => $form->id]);
    }

    public function test_submission_rejects_sessions_from_another_form_and_returns_conflict_for_past_sessions(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00', 'Asia/Jakarta'));
        $event = $this->openEvent();
        $form = $this->form($event);
        $this->slotPickerField($form);
        $past = $this->createFormSession($form, '2026-12-07', 'Lewat');
        $otherForm = $this->form($event);
        $foreignSession = $this->createFormSession($otherForm, '2026-12-10', 'Form lain');

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $form), ['session_id' => $foreignSession->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('session_id');

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $form), ['session_id' => $past->id])
            ->assertStatus(409);

        $this->assertDatabaseCount('form_answers', 0);
    }

    public function test_full_session_returns_409_then_rejected_registration_releases_its_seat(): void
    {
        $event = $this->openEvent(quota: 1);
        $form = $this->form($event);
        $field = $this->slotPickerField($form);
        $session = $this->createFormSession($form, now()->toDateString(), 'Pagi');
        $existingAnswer = FormAnswer::factory()->create([
            'form_id' => $form->id,
            'answers' => [$field->name => $session->id],
        ]);
        $participant = $this->member();
        $path = $this->submitPath($event, $form);

        $this->actingAs($participant)
            ->postJson($path, ['session_id' => $session->id])
            ->assertStatus(409);

        $existingAnswer->forceFill(['review_status' => FormAnswerReviewStatus::Rejected])->save();

        $this->actingAs($participant)
            ->postJson($path, ['session_id' => $session->id])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('form_answers', [
            'form_id' => $form->id,
            'user_id' => $participant->id,
        ]);
    }

    public function test_group_registration_reserves_one_seat_for_each_participant_on_the_shared_session(): void
    {
        $event = $this->openEvent(quota: 2);
        $form = $this->form($event, ['registration_mode' => 'team', 'team_size' => 2]);
        $field = $this->slotPickerField($form);
        $session = $this->createFormSession($form, now()->toDateString(), 'Pagi');
        FormAnswer::factory()->create([
            'form_id' => $form->id,
            'answers' => [$field->name => $session->id],
        ]);
        $leader = $this->member();
        $member = $this->member();

        $this->actingAs($leader)
            ->postJson($this->submitPath($event, $form), [
                'session_id' => $session->id,
                'team_member_emails' => [$member->email],
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('form_answers', 1);
    }

    public function test_export_and_registration_summary_show_session_date_and_label_instead_of_id(): void
    {
        $event = $this->openEvent();
        $form = $this->form($event);
        $field = $this->slotPickerField($form);
        $session = $this->createFormSession($form, '2026-12-14', 'Sesi sore');
        $answer = FormAnswer::factory()->create([
            'form_id' => $form->id,
            'answers' => [$field->name => $session->id],
        ]);

        $export = app(FormAnswersExportService::class);
        $fields = $export->fields($form);
        $sessionColumn = array_search('Pilih sesi', array_column($fields, 'label'), true);

        $this->assertNotFalse($sessionColumn);
        $csvValue = $export->csvRow($answer, $fields)[$sessionColumn + 9];
        $summary = app(RegistrationAnswersSummarizer::class)->summarizeForPortal($answer)['Pilih sesi'];

        foreach ([$csvValue, $summary] as $displayValue) {
            $this->assertStringContainsString('2026-12-14', $displayValue);
            $this->assertStringContainsString('Sesi sore', $displayValue);
            $this->assertStringNotContainsString($session->id, $displayValue);
        }
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function member(): User
    {
        $user = User::factory()->create();
        $user->assignRole('member');

        return $user;
    }

    private function openEvent(?User $owner = null, ?int $quota = 100): Event
    {
        return Event::factory()->create([
            'status' => EventStatus::Published,
            'registration_start' => now()->subDays(7),
            'registration_end' => now()->addDays(30),
            'quota' => $quota,
            'registered_count' => 0,
            'created_by' => $owner?->id,
        ]);
    }

    /** @param array<string, mixed> $metadata */
    private function form(Event $event, array $metadata = []): Form
    {
        return Form::factory()->create([
            'event_id' => $event->id,
            'visible_for' => [EventFormVisibility::Public->value],
            'closed_at' => now()->addDays(30),
            'metadata' => $metadata,
        ]);
    }

    private function slotPickerField(Form $form, string $name = 'session_id'): FormField
    {
        return FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'selectInput',
            'name' => $name,
            'label' => 'Pilih sesi',
            'order' => 1,
            'metadata' => [
                'builderType' => 'slot_picker',
                'is_multiple' => false,
                'rules' => ['required' => false],
            ],
        ]);
    }

    private function createFormSession(Form $form, string $date, string $label): FormSession
    {
        return FormSession::factory()->create([
            'form_id' => $form->id,
            'session_date' => $date,
            'label' => $label,
        ]);
    }

    /** @return array<string, mixed> */
    private function fieldPayload(string $name = 'session_id'): array
    {
        return [
            'id' => (string) Str::uuid(),
            'label' => 'Pilih sesi',
            'type' => 'select',
            'name' => $name,
            'order' => 1,
            'metadata' => [
                'builderType' => 'slot_picker',
                'is_multiple' => false,
                'rules' => ['required' => false],
            ],
        ];
    }

    private function fieldSavePath(Event $event, Form $form): string
    {
        return route('dashboard.events.forms.fields', ['event' => $event, 'form' => $form], false);
    }

    private function fillPath(Event $event, Form $form): string
    {
        return route('dashboard.events.forms.fill', ['event' => $event, 'form' => $form], false);
    }

    private function submitPath(Event $event, Form $form): string
    {
        return route('dashboard.forms.submission', ['event' => $event, 'form' => $form], false);
    }
}
