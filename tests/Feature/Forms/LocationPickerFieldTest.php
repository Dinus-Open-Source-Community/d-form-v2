<?php

namespace Tests\Feature\Forms;

use App\Enums\EventFormVisibility;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Models\User;
use App\Services\Registration\RegistrationAnswersSummarizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class LocationPickerFieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    public function test_location_picker_builder_validates_api_type_and_radius_center_metadata(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = $this->openEvent($admin);
        $form = $this->form($event);

        foreach ([
            [
                $this->fieldPayload('input', ['center' => null, 'radiusMeters' => 500]),
                'fields.0.metadata.center',
            ],
            [
                $this->fieldPayload('radio'),
                'fields.0.type',
            ],
            [
                $this->fieldPayload('input', ['center' => ['lat' => 91, 'lng' => 106.8]]),
                'fields.0.metadata.center.lat',
            ],
            [
                $this->fieldPayload('input', ['center' => ['lat' => -6.2, 'lng' => 181]]),
                'fields.0.metadata.center.lng',
            ],
            [
                $this->fieldPayload('input', ['center' => ['lat' => 0]]),
                'fields.0.metadata.center.lng',
            ],
            [
                $this->fieldPayload('input', ['radiusMeters' => 500.5]),
                'fields.0.metadata.radiusMeters',
            ],
            [
                $this->fieldPayload('input', ['rules' => ['required' => true, 'format' => 'currency']]),
                'fields.0.metadata.rules.format',
            ],
        ] as [$field, $error]) {
            $this->actingAs($admin)
                ->postJson($this->fieldSavePath($event, $form), ['fields' => [$field]])
                ->assertUnprocessable()
                ->assertJsonValidationErrors($error);
        }

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [$this->fieldPayload('input', [
                    'center' => ['lat' => -6.2, 'lng' => 106.8],
                    'radiusMeters' => 500,
                ])],
            ])
            ->assertOk();

        $field = FormField::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame('input', $field->input_type);
        $this->assertSame('location_picker', $field->metadata->get('builderType'));

        $unboundedForm = $this->form($event);
        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $unboundedForm), [
                'fields' => [$this->fieldPayload('input', ['center' => null, 'radiusMeters' => null])],
            ])
            ->assertOk();
    }

    public function test_location_answer_requires_valid_coordinates_and_label_within_radius(): void
    {
        $invalidAnswers = [
            ['lat' => 90.1, 'lng' => 0, 'label' => 'Titik di luar bumi'],
            ['lat' => 0, 'lng' => -180.1, 'label' => 'Titik di luar bumi'],
            ['lat' => 0.01, 'lng' => 0, 'label' => 'Di luar radius'],
            ['lat' => 0, 'lng' => 0, 'label' => str_repeat('x', 121)],
            ['lat' => 0, 'lng' => 0, 'label' => ''],
            ['lat' => 0, 'label' => 'Koordinat tidak lengkap'],
            ['lat' => 'utara', 'lng' => 0, 'label' => 'Koordinat bukan angka'],
            ['lat' => 0, 'lng' => 0],
        ];

        foreach ($invalidAnswers as $invalidAnswer) {
            $event = $this->openEvent();
            $form = $this->form($event);
            $this->locationField($form);

            $this->actingAs($this->member())
                ->postJson($this->submitPath($event, $form), ['location' => $invalidAnswer])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('location');
        }

        $event = $this->openEvent();
        $form = $this->form($event);
        $this->locationField($form);

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $form), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('location');
    }

    public function test_location_answer_accepts_numeric_coordinates_and_is_stored_as_numbers(): void
    {
        $event = $this->openEvent();
        $form = $this->form($event);
        $this->locationField($form, ['center' => ['lat' => -6.2, 'lng' => 106.8]]);

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $form), [
                'location' => ['lat' => '-6.2', 'lng' => '106.8', 'label' => 'Balai Kota'],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $answer = FormAnswer::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame([
            'lat' => -6.2,
            'lng' => 106.8,
            'label' => 'Balai Kota',
        ], $answer->answers['location']);
    }

    public function test_location_answer_allows_submission_without_a_radius_limit(): void
    {
        $event = $this->openEvent();
        $form = $this->form($event);
        $this->locationField($form, ['center' => null, 'radiusMeters' => null]);

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $form), [
                'location' => ['lat' => 90, 'lng' => 180, 'label' => 'Titik paling utara'],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    public function test_location_answer_export_is_readable_instead_of_json(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('admin');
        $event = $this->openEvent($owner);
        $form = $this->form($event);
        $this->locationField($form);
        FormAnswer::factory()->create([
            'form_id' => $form->id,
            'user_id' => User::factory()->create()->id,
            'answers' => [
                'location' => [
                    'lat' => -6.2,
                    'lng' => 106.8,
                    'label' => 'Balai Kota',
                ],
            ],
        ]);

        $response = $this->actingAs($owner)
            ->get(route('dashboard.events.forms.answers-csv', ['event' => $event, 'form' => $form]));

        $response->assertOk();
        $this->assertStringContainsString('Balai Kota (-6.2, 106.8)', $response->streamedContent());

        $zipResponse = $this->actingAs($owner)
            ->get(route('dashboard.events.forms.answers-zip', ['event' => $event, 'form' => $form]));
        $zipResponse->assertOk();

        $archivePath = tempnam(sys_get_temp_dir(), 'location-picker-export-');
        self::assertIsString($archivePath);

        try {
            self::assertTrue(copy($zipResponse->baseResponse->getFile()->getPathname(), $archivePath));
            $archive = new ZipArchive();
            self::assertTrue($archive->open($archivePath) === true);

            try {
                $this->assertStringContainsString(
                    'Balai Kota (-6.2, 106.8)',
                    (string) $archive->getFromName('jawaban.csv'),
                );
            } finally {
                $archive->close();
            }
        } finally {
            self::assertTrue(unlink($archivePath));
        }
    }

    public function test_location_answer_summaries_include_the_label_and_coordinates(): void
    {
        $event = $this->openEvent();
        $form = $this->form($event);
        $this->locationField($form);
        $answer = FormAnswer::factory()->create([
            'form_id' => $form->id,
            'user_id' => User::factory()->create()->id,
            'answers' => [
                'location' => [
                    'lat' => -6.2,
                    'lng' => 106.8,
                    'label' => 'Balai Kota',
                ],
            ],
        ]);

        $summary = app(RegistrationAnswersSummarizer::class)->summarizeForPortal($answer);

        $this->assertSame('Balai Kota (-6.2, 106.8)', $summary['Lokasi pilihan']);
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

    /** @param array<string, mixed> $metadataOverrides */
    private function locationField(Form $form, array $metadataOverrides = []): FormField
    {
        return FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'input',
            'name' => 'location',
            'label' => 'Lokasi pilihan',
            'order' => 1,
            'metadata' => [
                ...$this->locationMetadata(),
                'center' => ['lat' => 0, 'lng' => 0],
                'radiusMeters' => 1000,
                ...$metadataOverrides,
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function locationMetadata(): array
    {
        return [
            'type' => 'text',
            'builderType' => 'location_picker',
            'rules' => ['required' => true],
        ];
    }

    /** @param array<string, mixed> $metadataOverrides
     *  @return array<string, mixed>
     */
    private function fieldPayload(string $apiType, array $metadataOverrides = []): array
    {
        return [
            'id' => (string) Str::uuid(),
            'label' => 'Lokasi pilihan',
            'type' => $apiType,
            'name' => 'location',
            'order' => 1,
            'metadata' => [
                ...$this->locationMetadata(),
                'center' => ['lat' => 0, 'lng' => 0],
                'radiusMeters' => 1000,
                ...$metadataOverrides,
            ],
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
