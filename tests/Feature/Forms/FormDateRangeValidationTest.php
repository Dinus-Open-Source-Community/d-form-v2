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

class FormDateRangeValidationTest extends TestCase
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
     * @param array{min_date?: string, max_date?: string} $dateBounds
     */
    private function dateRangeField(Form $form, bool $required = true, array $dateBounds = []): FormField
    {
        return FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'datePicker',
            'name' => 'period',
            'label' => 'Periode',
            'order' => 1,
            'metadata' => [
                'builderType' => 'date',
                'range' => true,
                'rules' => ['required' => $required, ...$dateBounds],
            ],
        ]);
    }

    /** @return array{0: TestResponse, 1: Form} */
    private function submitRange(mixed $value, bool $required = true, array $dateBounds = []): array
    {
        $event = $this->openEvent();
        $form = $this->openForm($event);
        $this->dateRangeField($form, $required, $dateBounds);

        $response = $this->actingAs($this->member())->post(
            route('dashboard.forms.submission', ['event' => $event, 'form' => $form], false),
            ['period' => $value],
        );

        return [$response, $form];
    }

    public function test_valid_date_range_is_stored_as_an_ordered_array(): void
    {
        [$response, $form] = $this->submitRange(['2026-04-01', '2026-04-30']);

        $response
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $answer = FormAnswer::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame(['2026-04-01', '2026-04-30'], $answer->answers['period']);
    }

    #[DataProvider('invalidRangeAnswers')]
    public function test_submission_returns_422_for_invalid_or_partial_ranges(mixed $value): void
    {
        $event = $this->openEvent();
        $form = $this->openForm($event);
        $this->dateRangeField($form);

        $this->actingAs($this->member())
            ->postJson(
                route('dashboard.forms.submission', ['event' => $event, 'form' => $form], false),
                ['period' => $value],
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('period');

        $this->assertSame(0, FormAnswer::query()->where('form_id', $form->id)->count());
    }

    public static function invalidRangeAnswers(): array
    {
        return [
            'end before start' => [['2026-04-30', '2026-04-01']],
            'one endpoint' => [['2026-04-01']],
            'no endpoints' => [[]],
            'invalid date' => [['2026-02-30', '2026-04-01']],
        ];
    }

    public function test_optional_date_range_accepts_no_answer_but_not_partial_answer(): void
    {
        [$emptyResponse, $emptyForm] = $this->submitRange(null, required: false);
        $emptyResponse->assertSessionHasNoErrors();
        $emptyAnswer = FormAnswer::query()->where('form_id', $emptyForm->id)->firstOrFail();
        $this->assertNull($emptyAnswer->answers['period']);

        $event = $this->openEvent();
        $form = $this->openForm($event);
        $this->dateRangeField($form, required: false);

        $this->actingAs($this->member())
            ->postJson(
                route('dashboard.forms.submission', ['event' => $event, 'form' => $form], false),
                ['period' => ['2026-04-01', null]],
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('period');
    }

    public function test_range_applies_minimum_to_start_and_maximum_to_end(): void
    {
        [$beforeMinimum, $minimumForm] = $this->submitRange(
            ['2026-03-31', '2026-04-10'],
            dateBounds: ['min_date' => '2026-04-01'],
        );
        $beforeMinimum->assertSessionHasErrors('period');
        $this->assertSame(0, FormAnswer::query()->where('form_id', $minimumForm->id)->count());

        [$afterMaximum, $maximumForm] = $this->submitRange(
            ['2026-04-10', '2026-05-01'],
            dateBounds: ['max_date' => '2026-04-30'],
        );
        $afterMaximum->assertSessionHasErrors('period');
        $this->assertSame(0, FormAnswer::query()->where('form_id', $maximumForm->id)->count());
    }

    public function test_range_within_start_and_end_bounds_is_accepted(): void
    {
        [$response, $form] = $this->submitRange(
            ['2026-04-10', '2026-04-20'],
            dateBounds: [
                'min_date' => '2026-04-01',
                'max_date' => '2026-04-30',
            ],
        );

        $response->assertSessionHasNoErrors();
        $this->assertSame(1, FormAnswer::query()->where('form_id', $form->id)->count());
    }

    public function test_builder_accepts_and_persists_date_range_metadata(): void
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
                        'label' => 'Periode',
                        'type' => 'datePicker',
                        'name' => 'period',
                        'order' => 1,
                        'metadata' => [
                            'builderType' => 'date',
                            'range' => true,
                            'rules' => [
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
            ->where('name', 'period')
            ->firstOrFail();

        $this->assertSame('date', $field->metadata->get('builderType'));
        $this->assertTrue($field->metadata->get('range'));
    }

    public function test_builder_rejects_range_on_non_date_fields_and_date_subtypes(): void
    {
        $validator = $this->fieldValidator([
            'type' => 'input',
            'metadata' => [
                'type' => 'text',
                'builderType' => 'short_text',
                'range' => true,
            ],
        ]);

        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('fields.0.metadata.range', $validator->errors()->toArray());

        $datetimeValidator = $this->fieldValidator([
            'type' => 'datePicker',
            'metadata' => [
                'builderType' => 'date',
                'range' => true,
                'withTime' => true,
            ],
        ]);

        $this->assertFalse($datetimeValidator->passes());
        $this->assertArrayHasKey('fields.0.metadata.range', $datetimeValidator->errors()->toArray());

        $birthDateValidator = $this->fieldValidator([
            'type' => 'datePicker',
            'metadata' => [
                'builderType' => 'date',
                'range' => true,
                'validationPreset' => 'birth_date',
            ],
        ]);

        $this->assertFalse($birthDateValidator->passes());
        $this->assertArrayHasKey('fields.0.metadata.range', $birthDateValidator->errors()->toArray());
    }

    /**
     * @param array{type: string, metadata: array<string, mixed>} $field
     */
    private function fieldValidator(array $field): \Illuminate\Validation\Validator
    {
        $data = ['fields' => [[
            'label' => 'Periode',
            'type' => $field['type'],
            'name' => 'period',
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
