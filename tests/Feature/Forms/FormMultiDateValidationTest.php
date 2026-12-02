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
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FormMultiDateValidationTest extends TestCase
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

    /**
     * @param array{min?: int, max?: int, min_date?: string, max_date?: string} $constraints
     */
    private function multiDateField(Form $form, bool $required = true, array $constraints = []): FormField
    {
        return FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'datePicker',
            'name' => 'dates',
            'label' => 'Tanggal pilihan',
            'order' => 1,
            'metadata' => [
                'builderType' => 'date',
                'multiple' => true,
                'rules' => ['required' => $required, ...$constraints],
            ],
        ]);
    }

    /** @return array{0: TestResponse, 1: Form} */
    private function submitDates(array $values, bool $required = true, array $constraints = []): array
    {
        $event = $this->openEvent();
        $form = $this->openForm($event);
        $this->multiDateField($form, $required, $constraints);

        $response = $this->actingAs($this->member())->postJson(
            route('dashboard.forms.submission', ['event' => $event, 'form' => $form], false),
            $values,
        );

        return [$response, $form];
    }

    public function test_valid_multi_date_answer_is_stored_as_a_sorted_array(): void
    {
        [$response, $form] = $this->submitDates([
            'dates' => ['2026-04-01', '2026-04-10'],
        ], constraints: ['min' => 2, 'max' => 2]);

        $response->assertRedirect()->assertSessionHasNoErrors();

        $answer = FormAnswer::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame(['2026-04-01', '2026-04-10'], $answer->answers['dates']);
    }

    #[DataProvider('invalidDateSelections')]
    public function test_submission_returns_422_for_invalid_multi_date_values(array $values): void
    {
        [$response, $form] = $this->submitDates($values);

        $response->assertUnprocessable()->assertJsonValidationErrors('dates');
        $this->assertSame(0, FormAnswer::query()->where('form_id', $form->id)->count());
    }

    public static function invalidDateSelections(): array
    {
        return [
            'reversed dates' => [['dates' => ['2026-04-02', '2026-04-01']]],
            'duplicate dates' => [['dates' => ['2026-04-01', '2026-04-01']]],
            'invalid date' => [['dates' => ['2026-02-30']]],
            'missing required value' => [[]],
        ];
    }

    public function test_multi_date_enforces_minimum_and_maximum_selection_counts(): void
    {
        [$tooFew, $tooFewForm] = $this->submitDates(
            ['dates' => ['2026-04-01']],
            constraints: ['min' => 2, 'max' => 3],
        );
        $tooFew->assertUnprocessable()->assertJsonValidationErrors('dates');
        $this->assertSame(0, FormAnswer::query()->where('form_id', $tooFewForm->id)->count());

        [$tooMany, $tooManyForm] = $this->submitDates(
            ['dates' => ['2026-04-01', '2026-04-02', '2026-04-03']],
            constraints: ['min' => 1, 'max' => 2],
        );
        $tooMany->assertUnprocessable()->assertJsonValidationErrors('dates');
        $this->assertSame(0, FormAnswer::query()->where('form_id', $tooManyForm->id)->count());

        [$belowMinimum, $belowMinimumForm] = $this->submitDates(
            [],
            required: false,
            constraints: ['min' => 1],
        );
        $belowMinimum->assertUnprocessable()->assertJsonValidationErrors('dates');
        $this->assertSame(0, FormAnswer::query()->where('form_id', $belowMinimumForm->id)->count());
    }

    public function test_optional_multi_date_without_a_value_is_stored_as_an_empty_array(): void
    {
        [$response, $form] = $this->submitDates([], required: false);

        $response->assertSessionHasNoErrors();

        $answer = FormAnswer::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame([], $answer->answers['dates']);
    }

    public function test_multi_date_applies_calendar_bounds_to_every_selected_date(): void
    {
        [$response, $form] = $this->submitDates(
            ['dates' => ['2026-03-31', '2026-04-01']],
            constraints: ['min_date' => '2026-04-01'],
        );

        $response->assertUnprocessable()->assertJsonValidationErrors('dates');
        $this->assertSame(0, FormAnswer::query()->where('form_id', $form->id)->count());

        [$afterMaximum, $maximumForm] = $this->submitDates(
            ['dates' => ['2026-04-01', '2026-05-01']],
            constraints: ['max_date' => '2026-04-30'],
        );
        $afterMaximum->assertUnprocessable()->assertJsonValidationErrors('dates');
        $this->assertSame(0, FormAnswer::query()->where('form_id', $maximumForm->id)->count());
    }

    public function test_builder_accepts_and_persists_multi_date_metadata(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);

        $this->actingAs($admin)
            ->post(
                route('dashboard.events.forms.fields', ['event' => $event, 'form' => $form], false),
                [
                    'fields' => [[
                        'id' => (string) Str::uuid(),
                        'label' => 'Tanggal pilihan',
                        'type' => 'datePicker',
                        'name' => 'dates',
                        'order' => 1,
                        'metadata' => [
                            'builderType' => 'date',
                            'multiple' => true,
                            'rules' => [
                                'min' => 2,
                                'max' => 2,
                                'min_date' => '2026-04-01',
                                'max_date' => '2026-04-30',
                            ],
                        ],
                    ]],
                ],
            )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $field = FormField::query()
            ->where('form_id', $form->id)
            ->where('name', 'dates')
            ->firstOrFail();

        $this->assertTrue($field->metadata->get('multiple'));
        $this->assertSame(2, $field->metadata->get('rules')['min']);
        $this->assertSame(2, $field->metadata->get('rules')['max']);
    }

    public function test_builder_rejects_multi_date_on_other_types_and_conflicting_date_modes(): void
    {
        $textField = $this->fieldValidator([
            'type' => 'input',
            'metadata' => [
                'builderType' => 'short_text',
                'multiple' => true,
            ],
        ]);
        $this->assertFalse($textField->passes());

        $textFieldWithEqualBounds = $this->fieldValidator([
            'type' => 'input',
            'metadata' => [
                'type' => 'text',
                'rules' => ['min' => 2, 'max' => 2],
            ],
        ]);
        $this->assertFalse($textFieldWithEqualBounds->passes());
        $this->assertArrayHasKey(
            'fields.0.metadata.rules.max',
            $textFieldWithEqualBounds->errors()->toArray(),
        );

        $singleDateWithCountBounds = $this->fieldValidator([
            'type' => 'datePicker',
            'metadata' => [
                'builderType' => 'date',
                'rules' => ['min' => 1],
            ],
        ]);
        $this->assertFalse($singleDateWithCountBounds->passes());
        $this->assertArrayHasKey(
            'fields.0.metadata.rules.min',
            $singleDateWithCountBounds->errors()->toArray(),
        );

        foreach ([
            ['range' => true],
            ['withTime' => true],
            ['validationPreset' => 'birth_date'],
        ] as $conflictingMetadata) {
            $metadata = [
                'builderType' => 'date',
                'multiple' => true,
                ...$conflictingMetadata,
            ];
            $validator = $this->fieldValidator([
                'type' => 'datePicker',
                'metadata' => $metadata,
            ]);

            $this->assertFalse($validator->passes());
        }

        $reversedCountBounds = $this->fieldValidator([
            'type' => 'datePicker',
            'metadata' => [
                'builderType' => 'date',
                'multiple' => true,
                'rules' => ['min' => 3, 'max' => 2],
            ],
        ]);
        $this->assertFalse($reversedCountBounds->passes());
        $this->assertArrayHasKey(
            'fields.0.metadata.rules.max',
            $reversedCountBounds->errors()->toArray(),
        );

        $wrongBuilderType = $this->fieldValidator([
            'type' => 'datePicker',
            'metadata' => [
                'builderType' => 'datetime',
                'multiple' => true,
            ],
        ]);
        $this->assertFalse($wrongBuilderType->passes());
        $this->assertArrayHasKey(
            'fields.0.metadata.multiple',
            $wrongBuilderType->errors()->toArray(),
        );
    }

    /**
     * @param array{type: string, metadata: array<string, mixed>} $field
     */
    private function fieldValidator(array $field): \Illuminate\Validation\Validator
    {
        $data = ['fields' => [[
            'label' => 'Tanggal pilihan',
            'type' => $field['type'],
            'name' => 'dates',
            'order' => 1,
            'metadata' => $field['metadata'],
        ]]];

        $httpRequest = Request::create('http://localhost', 'POST', $data);
        $request = FieldModifyRequest::createFrom($httpRequest, new FieldModifyRequest());
        $validator = Validator::make($request->all(), $request->rules());
        $request->withValidator($validator);

        return $validator;
    }
}
