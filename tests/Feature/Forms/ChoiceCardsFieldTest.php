<?php

namespace Tests\Feature\Forms;

use App\Enums\EventFormVisibility;
use App\Enums\EventStatus;
use App\Enums\FormAnswerReviewStatus;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Models\User;
use App\Services\Form\FormPriceService;
use App\Services\Registration\FormAnswersExportService;
use App\Services\Registration\RegistrationAnswersSummarizer;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChoiceCardsFieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_choice_cards_builder_accepts_card_metadata_and_rejects_invalid_options(): void
    {
        $admin = $this->admin();
        $event = $this->openEvent($admin);
        $form = $this->form($event);

        foreach ([
            [['options' => []], 'fields.0.metadata.options'],
            [['options' => [
                $this->option('same-id', 'Pertama'),
                $this->option('same-id', 'Kedua'),
            ]], 'fields.0.metadata.options.1.id'],
            [['options' => [$this->option('one', 'Satu', price: -1)]], 'fields.0.metadata.options.0.price'],
            [['options' => [$this->option('one', 'Satu', quota: -1)]], 'fields.0.metadata.options.0.quota'],
            [['options' => [$this->option('one', 'Satu', image: 'data:image/png;base64,abc')]], 'fields.0.metadata.options.0.image'],
        ] as [$overrides, $error]) {
            $metadata = [...$this->choiceCardsMetadata($form), ...$overrides];

            $this->actingAs($admin)
                ->postJson($this->fieldSavePath($event, $form), [
                    'fields' => [$this->fieldPayload($metadata)],
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors($error);
        }

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [$this->fieldPayload($this->choiceCardsMetadata($form))],
            ])
            ->assertOk();

        $field = FormField::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame('radio', $field->input_type);
        $this->assertSame('choice_cards', $field->metadata->get('builderType'));
        $this->assertSame('form-images/'.$form->id.'/choice-one.webp', $field->metadata->get('options')[0]['image']);
    }

    public function test_choice_cards_submission_stores_one_option_id_and_rejects_unknown_or_multiple_values(): void
    {
        $event = $this->openEvent();
        $form = $this->form($event);
        $this->choiceCardsField($form);

        foreach ([
            ['option' => 'not-in-field'],
            ['option' => ['option-one', 'option-two']],
        ] as $input) {
            $this->actingAs($this->member())
                ->postJson($this->submitPath($event, $form), $input)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('option');
        }

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $form), ['option' => 'option-two'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $answer = FormAnswer::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame('option-two', $answer->answers['option']);
        $this->assertIsString($answer->answers['option']);

        $export = app(FormAnswersExportService::class);
        $exportFields = $export->fields($form);
        $this->assertSame('Paket B', $export->csvRow($answer, $exportFields)[9]);
        $this->assertSame(
            'Paket B',
            app(RegistrationAnswersSummarizer::class)->summarizeForPortal($answer)['Pilih paket'],
        );
    }

    public function test_choice_card_prices_do_not_change_server_calculated_form_price(): void
    {
        $event = $this->openEvent();
        $form = $this->form($event);
        $this->choiceCardsField($form, quota: null);

        $this->assertNull(app(FormPriceService::class)->basePrice($form));
    }

    public function test_team_reserves_choice_card_quota_for_each_participant(): void
    {
        $event = $this->openEvent();
        $form = $this->form($event);
        $form->update(['metadata' => ['registration_mode' => 'team', 'team_size' => 2]]);
        $this->choiceCardsField($form, quota: 1);
        $leader = $this->member();
        $teammate = $this->member();

        $this->actingAs($leader)
            ->postJson($this->submitPath($event, $form), [
                'option' => 'option-one',
                'team_member_emails' => [$teammate->email],
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('form_answers', 0);
    }

    public function test_exhausted_card_is_reported_unavailable_and_server_releases_quota_after_rejection(): void
    {
        $owner = $this->admin();
        $event = $this->openEvent($owner);
        $form = $this->form($event);
        $field = $this->choiceCardsField($form, quota: 1);
        $existingAnswer = FormAnswer::factory()->create([
            'form_id' => $form->id,
            'user_id' => $this->member()->id,
            'answers' => ['option' => 'option-one'],
        ]);

        $this->actingAs($this->member())
            ->get($this->fillPath($event, $form))
            ->assertInertia(fn ($page) => $page
                ->where('fields.0.metadata.options.0.available', false)
                ->where('fields.0.metadata.options.1.available', true));

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $form), ['option' => 'option-one'])
            ->assertStatus(409);

        $existingAnswer->forceFill(['review_status' => FormAnswerReviewStatus::Rejected])->save();

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $form), ['option' => 'option-one'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('choice_cards', $field->metadata->get('builderType'));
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

    private function openEvent(?User $owner = null): Event
    {
        return Event::factory()->create([
            'status' => EventStatus::Published,
            'registration_start' => now()->subDays(7),
            'registration_end' => now()->addDays(30),
            'quota' => 100,
            'registered_count' => 0,
            'created_by' => $owner?->id,
        ]);
    }

    private function form(Event $event): Form
    {
        return Form::factory()->create([
            'event_id' => $event->id,
            'visible_for' => [EventFormVisibility::Public->value],
            'closed_at' => now()->addDays(30),
        ]);
    }

    private function choiceCardsField(Form $form, ?int $quota = 1): FormField
    {
        return FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'radio',
            'name' => 'option',
            'label' => 'Pilih paket',
            'order' => 1,
            'metadata' => $this->choiceCardsMetadata($form, $quota),
        ]);
    }

    /** @return array<string, mixed> */
    private function choiceCardsMetadata(Form $form, ?int $quota = 1): array
    {
        return [
            'builderType' => 'choice_cards',
            'rules' => ['required' => false],
            'options' => [
                $this->option('option-one', 'Paket A', quota: $quota, image: 'form-images/'.$form->id.'/choice-one.webp'),
                $this->option('option-two', 'Paket B', quota: null),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function option(
        string $id,
        string $label,
        int $price = 0,
        ?int $quota = null,
        ?string $image = null,
    ): array {
        return [
            'id' => $id,
            'label' => $label,
            'image' => $image,
            'description' => 'Deskripsi '.$label,
            'price' => $price,
            'quota' => $quota,
        ];
    }

    /** @param array<string, mixed> $metadata
     *  @return array<string, mixed>
     */
    private function fieldPayload(array $metadata): array
    {
        return [
            'id' => (string) Str::uuid(),
            'label' => 'Pilih paket',
            'type' => 'radio',
            'name' => 'option',
            'order' => 1,
            'metadata' => $metadata,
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
