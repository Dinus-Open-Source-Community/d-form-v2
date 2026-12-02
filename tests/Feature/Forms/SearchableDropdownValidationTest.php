<?php

namespace Tests\Feature\Forms;

use App\Enums\EventFormVisibility;
use App\Enums\EventStatus;
use App\Http\Requests\FieldModifyRequest;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\TestCase;

class SearchableDropdownValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function member(): User
    {
        $user = User::factory()->create();
        $user->assignRole('member');

        return $user;
    }

    private function openEvent(): Event
    {
        return Event::factory()->create([
            'status' => EventStatus::Published,
            'registration_start' => now()->subDays(7),
            'registration_end' => now()->addDays(30),
            'quota' => 100,
            'registered_count' => 0,
        ]);
    }

    private function openForm(Event $event): Form
    {
        return Form::factory()->create([
            'event_id' => $event->id,
            'visible_for' => [EventFormVisibility::Public->value],
            'closed_at' => now()->addDays(30),
        ]);
    }

    private function searchableDropdownField(Form $form): FormField
    {
        return FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'selectInput',
            'name' => 'major',
            'label' => 'Program studi',
            'order' => 1,
            'metadata' => [
                'builderType' => 'dropdown',
                'is_multiple' => false,
                'searchable' => true,
                'rules' => ['required' => true, 'in' => 'Teknik Informatika,Sistem Informasi'],
                'optionChoices' => [
                    ['id' => 'option-cs', 'type' => 'text', 'label' => 'Teknik Informatika'],
                    ['id' => 'option-is', 'type' => 'text', 'label' => 'Sistem Informasi'],
                ],
            ],
        ]);
    }

    public function test_searchable_dropdown_stores_the_selected_option_id(): void
    {
        $event = $this->openEvent();
        $form = $this->openForm($event);
        $this->searchableDropdownField($form);

        $this->actingAs($this->member())
            ->postJson(
                route('dashboard.forms.submission', ['event' => $event, 'form' => $form], false),
                ['major' => 'option-is'],
            )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $answer = FormAnswer::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame('option-is', $answer->answers['major']);
    }

    public function test_backfilled_dropdown_accepts_the_generated_option_id(): void
    {
        $event = $this->openEvent();
        $form = $this->openForm($event);
        $field = FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'selectInput',
            'name' => 'major',
            'label' => 'Program studi',
            'order' => 1,
            'metadata' => [
                'builderType' => 'dropdown',
                'is_multiple' => false,
                'rules' => ['required' => true, 'in' => 'Teknik Informatika,Sistem Informasi'],
            ],
        ]);

        /** @var \Illuminate\Database\Migrations\Migration $migration */
        $migration = require database_path('migrations/2026_12_02_000001_backfill_searchable_dropdown_metadata.php');
        $migration->up();

        $optionChoices = $field->fresh()->metadata->get('optionChoices');
        $selectedOptionId = $optionChoices[1]['id'];

        $this->actingAs($this->member())
            ->postJson(
                route('dashboard.forms.submission', ['event' => $event, 'form' => $form], false),
                ['major' => $selectedOptionId],
            )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $answer = FormAnswer::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame($selectedOptionId, $answer->answers['major']);
    }

    public function test_searchable_dropdown_rejects_an_unknown_id_or_an_option_label(): void
    {
        foreach (['option-unknown', 'Teknik Informatika'] as $value) {
            $event = $this->openEvent();
            $form = $this->openForm($event);
            $this->searchableDropdownField($form);

            $this->actingAs($this->member())
                ->postJson(
                    route('dashboard.forms.submission', ['event' => $event, 'form' => $form], false),
                    ['major' => $value],
                )
                ->assertUnprocessable()
                ->assertJsonValidationErrors('major');
        }

        $this->assertDatabaseCount('form_answers', 0);
    }

    public function test_builder_accepts_and_persists_searchable_static_dropdown(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);

        $this->actingAs($admin)
            ->post(
                route('dashboard.events.forms.fields', ['event' => $event, 'form' => $form], false),
                ['fields' => [$this->builderFieldData()]],
            )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $field = FormField::query()
            ->where('form_id', $form->id)
            ->where('name', 'major')
            ->firstOrFail();
        $this->assertTrue($field->metadata->get('searchable'));
        $this->assertSame('option-cs', $field->metadata->get('optionChoices')[0]['id']);
    }

    public function test_builder_rejects_searchable_dropdown_without_static_unique_option_ids(): void
    {
        $invalidFields = [
            'missing option ids' => [
                'type' => 'select',
                'metadata' => [
                    'builderType' => 'dropdown',
                    'is_multiple' => false,
                    'searchable' => true,
                    'optionChoices' => [['label' => 'Without id']],
                ],
            ],
            'duplicate option ids' => [
                'type' => 'select',
                'metadata' => [
                    'builderType' => 'dropdown',
                    'is_multiple' => false,
                    'searchable' => true,
                    'optionChoices' => [
                        ['id' => 'same', 'label' => 'First'],
                        ['id' => 'same', 'label' => 'Second'],
                    ],
                ],
            ],
            'dynamic options' => [
                'type' => 'select',
                'metadata' => [
                    'builderType' => 'dropdown',
                    'is_multiple' => false,
                    'searchable' => true,
                    'options_source' => 'du_catalog',
                ],
            ],
            'multiple selection' => [
                'type' => 'select',
                'metadata' => [
                    'builderType' => 'dropdown',
                    'is_multiple' => true,
                    'searchable' => true,
                    'optionChoices' => [['id' => 'one', 'label' => 'One']],
                ],
            ],
            'wrong builder type' => [
                'type' => 'radio',
                'metadata' => [
                    'builderType' => 'radio',
                    'is_multiple' => false,
                    'searchable' => true,
                    'optionChoices' => [['id' => 'one', 'label' => 'One']],
                ],
            ],
        ];

        foreach ($invalidFields as $invalidField) {
            $fieldData = $this->builderFieldData();
            $fieldData['type'] = $invalidField['type'];
            $fieldData['metadata'] = $invalidField['metadata'];
            $validator = $this->fieldValidator($fieldData);

            $this->assertFalse($validator->passes());
        }
    }

    /** @return array<string, mixed> */
    private function builderFieldData(): array
    {
        return [
            'id' => (string) Str::uuid(),
            'label' => 'Program studi',
            'type' => 'select',
            'name' => 'major',
            'order' => 1,
            'metadata' => [
                'builderType' => 'dropdown',
                'is_multiple' => false,
                'searchable' => true,
                'rules' => [
                    'required' => true,
                    'in' => 'Teknik Informatika,Sistem Informasi',
                ],
                'optionChoices' => [
                    ['id' => 'option-cs', 'type' => 'text', 'label' => 'Teknik Informatika'],
                    ['id' => 'option-is', 'type' => 'text', 'label' => 'Sistem Informasi'],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $field
     */
    private function fieldValidator(array $field): \Illuminate\Validation\Validator
    {
        $httpRequest = Request::create('http://localhost', 'POST', ['fields' => [$field]]);
        $request = FieldModifyRequest::createFrom($httpRequest, new FieldModifyRequest());
        $validator = Validator::make($request->all(), $request->rules());
        $request->withValidator($validator);

        return $validator;
    }
}
