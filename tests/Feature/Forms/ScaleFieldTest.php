<?php

namespace Tests\Feature\Forms;

use App\Enums\EventFormVisibility;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScaleFieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    public function test_scale_builder_requires_a_valid_integer_range_with_at_most_five_points(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = $this->openEvent($admin);
        $form = $this->form($event);

        foreach ([
            [['scaleMin' => 5, 'scaleMax' => 5], 'fields.0.metadata.scaleMax'],
            [['scaleMin' => 6, 'scaleMax' => 5], 'fields.0.metadata.scaleMax'],
            [['scaleMin' => 1, 'scaleMax' => 6], 'fields.0.metadata.scaleMax'],
            [['scaleMin' => 1.5, 'scaleMax' => 5], 'fields.0.metadata.scaleMin'],
            [['scaleMin' => null, 'scaleMax' => 5], 'fields.0.metadata.scaleMin'],
        ] as [$bounds, $error]) {
            $this->actingAs($admin)
                ->postJson($this->fieldSavePath($event, $form), [
                    'fields' => [$this->fieldPayload($bounds)],
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors($error);
        }

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [$this->fieldPayload([
                    'scaleMin' => 1,
                    'scaleMax' => 5,
                ])],
            ])
            ->assertOk();

        $field = FormField::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame('input', $field->input_type);
        $this->assertSame('scale', $field->metadata->get('builderType'));
    }

    public function test_scale_answer_must_be_a_required_integer_within_the_configured_range_and_is_stored_as_number(): void
    {
        foreach ([3.5, 6, null] as $invalidAnswer) {
            $event = $this->openEvent();
            $form = $this->form($event);
            $this->scaleField($form);

            $this->actingAs($this->member())
                ->postJson($this->submitPath($event, $form), ['satisfaction' => $invalidAnswer])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('satisfaction');
        }

        $event = $this->openEvent();
        $form = $this->form($event);
        $this->scaleField($form);

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $form), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('satisfaction');

        $event = $this->openEvent();
        $form = $this->form($event);
        $this->scaleField($form);

        foreach ([1, 3, 5] as $value) {
            $this->actingAs($this->member())
                ->postJson($this->submitPath($event, $form), ['satisfaction' => (string) $value])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $storedValues = FormAnswer::query()
            ->where('form_id', $form->id)
            ->get(['answers'])
            ->map(static fn (FormAnswer $answer): mixed => $answer->answers['satisfaction'])
            ->all();
        sort($storedValues);
        $this->assertSame([1, 3, 5], $storedValues);
    }

    public function test_scale_answer_export_includes_label_for_endpoints_and_integer_midpoint(): void
    {
        $owner = $this->admin();
        $event = $this->openEvent($owner);
        $form = $this->form($event);
        $field = $this->scaleField($form, 1, 5);

        foreach ([1, 3, 5] as $value) {
            FormAnswer::factory()->create([
                'form_id' => $form->id,
                'user_id' => User::factory()->create()->id,
                'answers' => ['satisfaction' => $value],
            ]);
        }

        $response = $this->actingAs($owner)
            ->get(route('dashboard.events.forms.answers-csv', ['event' => $event, 'form' => $form]));

        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('1 - Sangat tidak puas', $content);
        $this->assertStringContainsString('3 - Netral', $content);
        $this->assertStringContainsString('5 - Sangat puas', $content);
        $this->assertSame('scale', $field->metadata->get('builderType'));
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

    private function scaleField(Form $form, int $minimum = 1, int $maximum = 5): FormField
    {
        return FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'input',
            'name' => 'satisfaction',
            'label' => 'Kepuasan peserta',
            'order' => 1,
            'metadata' => [
                ...$this->scaleMetadata(['scaleMin' => $minimum, 'scaleMax' => $maximum]),
                'minLabel' => 'Sangat tidak puas',
                'maxLabel' => 'Sangat puas',
                'middleLabel' => 'Netral',
            ],
        ]);
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private function scaleMetadata(array $overrides = []): array
    {
        return [
            'type' => 'number',
            'builderType' => 'scale',
            'rules' => ['required' => true],
            ...$overrides,
        ];
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private function fieldPayload(array $overrides = []): array
    {
        return [
            'id' => (string) Str::uuid(),
            'label' => 'Kepuasan peserta',
            'type' => 'input',
            'name' => 'satisfaction',
            'order' => 1,
            'metadata' => $this->scaleMetadata([
                'scaleMin' => 1,
                'scaleMax' => 5,
                ...$overrides,
            ]),
        ];
    }

    private function fieldSavePath(Event $event, Form $form): string
    {
        return route('dashboard.events.forms.fields', ['event' => $event, 'form' => $form], false);
    }

    private function submitPath(Event $event, Form $form): string
    {
        return route('dashboard.forms.submission', ['event' => $event, 'form' => $form], false);
    }
}
