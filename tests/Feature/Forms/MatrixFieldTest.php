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

class MatrixFieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    public function test_matrix_builder_requires_non_empty_unique_rows_and_columns(): void
    {
        $admin = $this->admin();
        $event = $this->openEvent($admin);
        $form = $this->form($event);

        foreach ([
            [['rows' => []], 'fields.0.metadata.rows'],
            [['columns' => []], 'fields.0.metadata.columns'],
            [['rows' => [
                ['id' => 'same-row', 'label' => 'Baris 1'],
                ['id' => 'same-row', 'label' => 'Baris 2'],
            ]], 'fields.0.metadata.rows'],
            [['columns' => [
                ['id' => 'same-column', 'label' => 'Kolom 1'],
                ['id' => 'same-column', 'label' => 'Kolom 2'],
            ]], 'fields.0.metadata.columns'],
            [['rows' => [['id' => 'row-one', 'label' => ' ']]], 'fields.0.metadata.rows.0.label'],
        ] as [$metadataOverrides, $error]) {
            $metadata = [...$this->matrixMetadata(), ...$metadataOverrides];

            $this->actingAs($admin)
                ->postJson($this->fieldSavePath($event, $form), [
                    'fields' => [$this->fieldPayload($metadata)],
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors($error);
        }

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [$this->fieldPayload($this->matrixMetadata())],
            ])
            ->assertOk();

        $field = FormField::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame('checkbox', $field->input_type);
        $this->assertSame('matrix', $field->metadata->get('builderType'));
    }

    public function test_matrix_submission_requires_rows_and_rejects_unknown_row_or_column_ids(): void
    {
        foreach ([
            [[], 'matrix'],
            [['row-one' => 'column-one'], 'matrix'],
            [['row-one' => 'unknown-column', 'row-two' => 'column-two'], 'matrix'],
            [['unknown-row' => 'column-one', 'row-two' => 'column-two'], 'matrix'],
        ] as [$submittedMatrix, $errorKey]) {
            $event = $this->openEvent();
            $form = $this->form($event);
            $this->matrixField($form);

            $this->actingAs($this->member())
                ->postJson($this->submitPath($event, $form), ['matrix' => $submittedMatrix])
                ->assertUnprocessable()
                ->assertJsonValidationErrors($errorKey);
        }
    }

    public function test_matrix_answer_is_stored_in_metadata_row_order(): void
    {
        $event = $this->openEvent();
        $form = $this->form($event);
        $this->matrixField($form);

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $form), [
                'matrix' => [
                    'row-two' => 'column-two',
                    'row-one' => 'column-one',
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $answer = FormAnswer::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame(
            ['row-one' => 'column-one', 'row-two' => 'column-two'],
            $answer->answers['matrix'],
        );
    }

    public function test_optional_matrix_accepts_no_answer_and_required_matrix_needs_one_row(): void
    {
        $event = $this->openEvent();
        $optionalForm = $this->form($event);
        $this->matrixField($optionalForm, requiredPerRow: false, required: false);

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $optionalForm), [])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $requiredForm = $this->form($event);
        $this->matrixField($requiredForm, requiredPerRow: false, required: true);

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $requiredForm), ['matrix' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('matrix');

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $requiredForm), [
                'matrix' => ['row-two' => 'column-two'],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    public function test_matrix_export_has_one_labeled_column_per_row_and_no_json_answer(): void
    {
        $owner = $this->admin();
        $event = $this->openEvent($owner);
        $form = $this->form($event);
        $this->matrixField($form);
        FormAnswer::factory()->create([
            'form_id' => $form->id,
            'user_id' => User::factory()->create()->id,
            'answers' => [
                'matrix' => [
                    'row-two' => 'column-two',
                    'row-one' => 'column-one',
                ],
            ],
        ]);

        $response = $this->actingAs($owner)
            ->get(route('dashboard.events.forms.answers-csv', ['event' => $event, 'form' => $form]));

        $response->assertOk();
        $content = $response->streamedContent();

        $this->assertStringContainsString('Penilaian - Kerapihan', $content);
        $this->assertStringContainsString('Penilaian - Ketepatan waktu', $content);
        $this->assertStringContainsString('Kerapihan: Baik', $content);
        $this->assertStringContainsString('Ketepatan waktu: Sangat baik', $content);
        $this->assertStringNotContainsString('row-one', $content);
        $this->assertStringNotContainsString('column-one', $content);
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

    private function matrixField(Form $form, bool $requiredPerRow = true, bool $required = false): FormField
    {
        return FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'checkbox',
            'name' => 'matrix',
            'label' => 'Penilaian',
            'order' => 1,
            'metadata' => [
                ...$this->matrixMetadata(),
                'requiredPerRow' => $requiredPerRow,
                'rules' => ['required' => $required],
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function matrixMetadata(): array
    {
        return [
            'builderType' => 'matrix',
            'requiredPerRow' => true,
            'rows' => [
                ['id' => 'row-one', 'label' => 'Kerapihan'],
                ['id' => 'row-two', 'label' => 'Ketepatan waktu'],
            ],
            'columns' => [
                ['id' => 'column-one', 'label' => 'Baik'],
                ['id' => 'column-two', 'label' => 'Sangat baik'],
            ],
        ];
    }

    /** @param array<string, mixed> $metadata
     *  @return array<string, mixed>
     */
    private function fieldPayload(array $metadata): array
    {
        return [
            'id' => (string) Str::uuid(),
            'label' => 'Penilaian',
            'type' => 'checkbox',
            'name' => 'matrix',
            'order' => 1,
            'metadata' => $metadata,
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
