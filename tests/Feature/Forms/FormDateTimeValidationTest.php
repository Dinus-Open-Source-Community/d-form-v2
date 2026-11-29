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

class FormDateTimeValidationTest extends TestCase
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
    private function datetimeField(Form $form, bool $required = true, array $dateBounds = []): FormField
    {
        return FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'datePicker',
            'name' => 'meeting_at',
            'label' => 'Waktu pertemuan',
            'order' => 1,
            'metadata' => [
                'builderType' => 'date',
                'withTime' => true,
                'rules' => ['required' => $required, ...$dateBounds],
            ],
        ]);
    }

    /** @return array{0: TestResponse, 1: Form} */
    private function submitDatetime(string $value, bool $required = true, array $dateBounds = []): array
    {
        $event = $this->openEvent();
        $form = $this->openForm($event);
        $this->datetimeField($form, $required, $dateBounds);

        $response = $this->actingAs($this->member())->post(
            route('dashboard.forms.submission', ['event' => $event, 'form' => $form], false),
            ['meeting_at' => $value],
        );

        return [$response, $form];
    }

    public function test_datetime_submission_preserves_the_jakarta_offset(): void
    {
        [$response, $form] = $this->submitDatetime('2026-11-29T18:40:00+07:00');

        $response
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $answer = FormAnswer::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame('2026-11-29T18:40:00+07:00', $answer->answers['meeting_at']);
    }

    #[DataProvider('invalidDatetimeValues')]
    public function test_datetime_submission_rejects_missing_or_invalid_datetime_parts(string $value): void
    {
        [$response, $form] = $this->submitDatetime($value);

        $response->assertSessionHasErrors('meeting_at');
        $this->assertSame(0, FormAnswer::query()->where('form_id', $form->id)->count());
    }

    public static function invalidDatetimeValues(): array
    {
        return [
            'date without time' => ['2026-11-29'],
            'time without date' => ['18:40:00+07:00'],
            'no offset' => ['2026-11-29T18:40:00'],
            'UTC offset' => ['2026-11-29T11:40:00Z'],
            'different offset' => ['2026-11-29T18:40:00+08:00'],
            'invalid calendar date' => ['2026-02-30T18:40:00+07:00'],
        ];
    }

    public function test_datetime_submission_compares_minimum_and_maximum_times(): void
    {
        [$belowMinimum, $belowForm] = $this->submitDatetime(
            '2026-11-29T18:59:59+07:00',
            dateBounds: [
                'min_date' => '2026-11-29T19:00:00+07:00',
                'max_date' => '2026-11-29T20:00:00+07:00',
            ],
        );

        $belowMinimum->assertSessionHasErrors('meeting_at');
        $this->assertSame(0, FormAnswer::query()->where('form_id', $belowForm->id)->count());

        [$aboveMaximum, $aboveForm] = $this->submitDatetime(
            '2026-11-29T20:00:01+07:00',
            dateBounds: [
                'min_date' => '2026-11-29T19:00:00+07:00',
                'max_date' => '2026-11-29T20:00:00+07:00',
            ],
        );

        $aboveMaximum->assertSessionHasErrors('meeting_at');
        $this->assertSame(0, FormAnswer::query()->where('form_id', $aboveForm->id)->count());
    }

    public function test_datetime_submission_accepts_inclusive_time_bounds(): void
    {
        [$atMinimum, $minimumForm] = $this->submitDatetime(
            '2026-11-29T19:00:00+07:00',
            dateBounds: [
                'min_date' => '2026-11-29T19:00:00+07:00',
                'max_date' => '2026-11-29T20:00:00+07:00',
            ],
        );
        $atMinimum->assertSessionHasNoErrors();
        $this->assertSame(1, FormAnswer::query()->where('form_id', $minimumForm->id)->count());

        [$atMaximum, $maximumForm] = $this->submitDatetime(
            '2026-11-29T20:00:00+07:00',
            dateBounds: [
                'min_date' => '2026-11-29T19:00:00+07:00',
                'max_date' => '2026-11-29T20:00:00+07:00',
            ],
        );
        $atMaximum->assertSessionHasNoErrors();
        $this->assertSame(1, FormAnswer::query()->where('form_id', $maximumForm->id)->count());
    }

    public function test_optional_datetime_can_be_left_empty(): void
    {
        $event = $this->openEvent();
        $form = $this->openForm($event);
        $this->datetimeField($form, required: false);

        $response = $this->actingAs($this->member())->post(
            route('dashboard.forms.submission', ['event' => $event, 'form' => $form], false),
            ['meeting_at' => ''],
        );

        $response
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    public function test_builder_accepts_datetime_flag_and_offset_aware_bounds(): void
    {
        $validator = $this->fieldValidator([
            'type' => 'datePicker',
            'metadata' => [
                'builderType' => 'date',
                'withTime' => true,
                'rules' => [
                    'min_date' => '2026-11-29T19:00:00+07:00',
                    'max_date' => '2026-11-29T20:00:00+07:00',
                ],
            ],
        ]);

        $this->assertTrue($validator->passes(), $validator->errors()->first());
    }

    public function test_builder_rejects_datetime_flag_on_non_date_field(): void
    {
        $validator = $this->fieldValidator([
            'type' => 'input',
            'metadata' => [
                'type' => 'text',
                'builderType' => 'short_text',
                'withTime' => true,
            ],
        ]);

        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('fields.0.metadata.withTime', $validator->errors()->toArray());
    }

    public function test_builder_rejects_datetime_flag_with_birth_date_preset(): void
    {
        $validator = $this->fieldValidator([
            'type' => 'datePicker',
            'metadata' => [
                'builderType' => 'date',
                'withTime' => true,
                'validationPreset' => 'birth_date',
            ],
        ]);

        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('fields.0.metadata.withTime', $validator->errors()->toArray());
    }

    public function test_builder_rejects_date_only_bounds_for_datetime_fields(): void
    {
        $validator = $this->fieldValidator([
            'type' => 'datePicker',
            'metadata' => [
                'builderType' => 'date',
                'withTime' => true,
                'rules' => ['min_date' => '2026-11-29'],
            ],
        ]);

        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('fields.0.metadata.rules.min_date', $validator->errors()->toArray());
    }

    public function test_builder_compares_datetime_bound_order_including_time(): void
    {
        $validator = $this->fieldValidator([
            'type' => 'datePicker',
            'metadata' => [
                'builderType' => 'date',
                'withTime' => true,
                'rules' => [
                    'min_date' => '2026-11-29T20:00:00+07:00',
                    'max_date' => '2026-11-29T19:00:00+07:00',
                ],
            ],
        ]);

        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('fields.0.metadata.rules.max_date', $validator->errors()->toArray());
    }

    public function test_builder_persists_datetime_metadata_on_date_picker_fields(): void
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
                        'label' => 'Waktu pertemuan',
                        'type' => 'datePicker',
                        'name' => 'meeting_at',
                        'order' => 1,
                        'metadata' => [
                            'builderType' => 'date',
                            'withTime' => true,
                        ],
                    ]],
                ],
            )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $field = FormField::query()
            ->where('form_id', $form->id)
            ->where('name', 'meeting_at')
            ->firstOrFail();

        $this->assertSame('datePicker', $field->input_type);
        $this->assertSame('date', $field->metadata->get('builderType'));
        $this->assertTrue($field->metadata->get('withTime'));
    }

    /**
     * @param array{type: string, metadata: array<string, mixed>} $field
     */
    private function fieldValidator(array $field): \Illuminate\Validation\Validator
    {
        $data = ['fields' => [[
            'label' => 'Waktu pertemuan',
            'type' => $field['type'],
            'name' => 'meeting_at',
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
