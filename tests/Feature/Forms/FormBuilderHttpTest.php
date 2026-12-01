<?php

namespace Tests\Feature\Forms;

use App\Models\Event;
use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Models\FormSession;
use App\Models\User;
use App\Http\Middleware\HandleInertiaRequests;
use App\Services\Du\DuCourseFieldService;
use App\Support\FormFieldsRequestValidation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FormBuilderHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_can_batch_save_fields_with_order(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);

        $f1 = [
            'id' => (string) Str::uuid(),
            'label' => 'Name',
            'type' => 'input',
            'name' => 'full_name',
            'order' => 1,
            'metadata' => ['type' => 'text', 'rules' => ['required' => true]],
        ];
        $f2 = [
            'id' => (string) Str::uuid(),
            'label' => 'Note',
            'type' => 'textarea',
            'name' => 'note',
            'order' => 2,
            'metadata' => ['placeholder' => '', 'rules' => []],
        ];

        $this->actingAs($admin)
            ->post($this->fieldSavePath($event, $form), [
                'fields' => [$f1, $f2],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('form_fields', [
            'form_id' => $form->id,
            'name' => 'full_name',
            'input_type' => 'input',
            'order' => 1,
        ]);
        $this->assertDatabaseHas('form_fields', [
            'form_id' => $form->id,
            'name' => 'note',
            'input_type' => 'textarea',
        ]);
    }

    public function test_form_show_includes_schedule_and_submission_state(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);
        $session = FormSession::factory()->create([
            'form_id' => $form->id,
            'session_date' => '2026-12-07',
            'label' => 'Pagi',
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard.events.forms.show', ['event' => $event, 'form' => $form]))
            ->assertInertia(
                fn (Assert $page) => $page
                ->component('Dashboard/Events/Forms/Show')
                ->where('hasSubmissions', false)
                ->where('sessions', [[
                    'id' => $session->id,
                    'session_date' => '2026-12-07',
                    'label' => 'Pagi',
                    'attendance_count' => 0,
                ]])
            );
    }

    public function test_form_show_omits_answer_payload_outside_answers_tab(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);
        FormAnswer::factory()->create([
            'form_id' => $form->id,
            'user_id' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard.events.forms.show', ['event' => $event, 'form' => $form]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Events/Forms/Show')
                ->where('hasSubmissions', true)
                ->has('exportUrls')
                ->missing('submissions')
                ->missing('submissionsCount')
                ->missing('submissionsPagination')
                ->missing('selectableSubmissionIds')
                ->missing('bulkSelectableTotal'));
    }

    public function test_form_show_includes_answer_payload_for_answers_tab(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);
        FormAnswer::factory()->create([
            'form_id' => $form->id,
            'user_id' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard.events.forms.show', [
                'event' => $event,
                'form' => $form,
                'tab' => 'jawaban',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Events/Forms/Show')
                ->has('submissions', 1)
                ->where('submissionsCount', 1)
                ->where('submissionsPagination.total', 1)
                ->where('bulkSelectableLimit', 100));
    }

    public function test_upload_metadata_survives_field_save_and_reload(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);
        $fieldId = (string) Str::uuid();
        $metadata = [
            'builderType' => 'file_upload',
            'multiple' => true,
            'allowed_mime_types' => [
                'application/pdf',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ],
            'accepts' => 'pdf,docx',
            'max_files' => 4,
            'max_total_size_kb' => 8192,
            'rules' => [
                'mimes' => 'pdf,docx',
                'max_size' => 5120,
            ],
        ];

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [[
                    'id' => $fieldId,
                    'label' => 'Documents',
                    'type' => 'fileUpload',
                    'name' => 'documents',
                    'order' => 1,
                    'metadata' => $metadata,
                ]],
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $stored = FormField::query()->whereKey($fieldId)->firstOrFail();
        $this->assertEquals($metadata, $stored->metadata->toArray());

        $this->actingAs($admin)
            ->get(route('dashboard.events.forms.show', ['event' => $event, 'form' => $form]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Events/Forms/Show')
                ->where('fields.0.id', $fieldId)
                ->where('fields.0.metadata.multiple', true)
                ->where('fields.0.metadata.allowed_mime_types', $metadata['allowed_mime_types'])
                ->where('fields.0.metadata.max_files', 4)
                ->where('fields.0.metadata.max_total_size_kb', 8192));
    }

    public function test_rejects_duplicate_field_names_in_same_request(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);

        $row = static fn (string $id) => [
            'id' => $id,
            'label' => 'A',
            'type' => 'input',
            'name' => 'dup',
            'order' => 1,
            'metadata' => ['type' => 'text', 'rules' => []],
        ];

        $this->actingAs($admin)
            ->post($this->fieldSavePath($event, $form), [
                'fields' => [
                    $row((string) Str::uuid()),
                    array_merge($row((string) Str::uuid()), ['order' => 2]),
                ],
            ])
            ->assertInvalid(['fields']);
    }

    public function test_rejects_conflicting_name_with_existing_row(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);

        FormField::factory()->create([
            'form_id' => $form->id,
            'name' => 'taken',
            'input_type' => 'input',
            'label' => 'Old',
            'order' => 1,
            'metadata' => ['type' => 'text', 'rules' => []],
        ]);

        $this->actingAs($admin)
            ->post($this->fieldSavePath($event, $form), [
                'fields' => [
                    [
                        'id' => (string) Str::uuid(),
                        'label' => 'New',
                        'type' => 'input',
                        'name' => 'taken',
                        'order' => 2,
                        'metadata' => ['type' => 'text', 'rules' => []],
                    ],
                ],
            ])
            ->assertSessionHasErrors([
                'fields.0.name' => __('validation.field_name_conflict', ['value' => 'taken']),
            ]);
    }

    public function test_member_cannot_save_fields(): void
    {
        $member = User::factory()->create();
        $member->assignRole('member');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);

        $this->actingAs($member)
            ->post($this->fieldSavePath($event, $form), [
                'fields' => [
                    [
                        'id' => (string) Str::uuid(),
                        'label' => 'A',
                        'type' => 'input',
                        'name' => 'a',
                        'order' => 1,
                        'metadata' => ['type' => 'text', 'rules' => []],
                    ],
                ],
            ])
            ->assertRedirect(route('dashboard.user.events'));
    }

    public function test_invalid_field_payload_returns_validation_error_without_writing(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [[
                    'type' => 'input',
                    'name' => 'missing_label',
                    'order' => 1,
                    'metadata' => ['type' => 'text', 'rules' => []],
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fields.0.label']);

        $this->assertDatabaseCount('form_fields', 0);
    }

    public function test_unknown_builder_type_is_rejected_without_writing(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [[
                    'label' => 'Unsupported',
                    'type' => 'input',
                    'name' => 'unsupported',
                    'order' => 1,
                    'metadata' => [
                        'type' => 'text',
                        'builderType' => 'unknown_builder_type',
                        'rules' => [],
                    ],
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fields.0.metadata.builderType']);

        $this->assertDatabaseCount('form_fields', 0);
    }

    public function test_unexpected_database_failure_returns_json_500_with_request_id(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);
        $otherForm = Form::factory()->create(['event_id' => $event->id]);
        $existingField = FormField::factory()->create(['form_id' => $otherForm->id]);
        $requestId = (string) Str::uuid();

        Log::spy();

        $response = $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [[
                    'id' => $existingField->id,
                    'label' => 'Duplicate ID',
                    'type' => 'input',
                    'name' => 'duplicate_id',
                    'order' => 1,
                    'metadata' => ['type' => 'text', 'rules' => []],
                ]],
            ], ['X-Request-ID' => $requestId]);

        $response
            ->assertInternalServerError()
            ->assertJson([
                'ok' => false,
                'message' => 'Fields cannot be saved',
                'request_id' => $requestId,
            ])
            ->assertHeader('X-Request-ID', $requestId);

        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context): bool => $message === 'form_fields_save_failed'
                && ($context['request_id'] ?? null) === $requestId
                && isset($context['exception_class']),
        );

        $this->assertDatabaseCount('form_fields', 1);
        $this->assertDatabaseHas('form_fields', [
            'id' => $existingField->id,
            'form_id' => $existingField->form_id,
        ]);
    }

    public function test_unexpected_failure_returns_inertia_500_with_request_id(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);
        $otherForm = Form::factory()->create(['event_id' => $event->id]);
        $existingField = FormField::factory()->create(['form_id' => $otherForm->id]);
        $requestId = (string) Str::uuid();

        $response = $this->actingAs($admin)
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
                'X-Request-ID' => $requestId,
            ])
            ->post($this->fieldSavePath($event, $form), [
                'fields' => [[
                    'id' => $existingField->id,
                    'label' => 'Duplicate ID',
                    'type' => 'input',
                    'name' => 'duplicate_id',
                    'order' => 1,
                    'metadata' => ['type' => 'text', 'rules' => []],
                ]],
            ]);

        $response
            ->assertStatus(500)
            ->assertHeader('X-Request-ID', $requestId)
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'Error')
            ->assertJsonPath('props.status', 500);
    }

    public function test_empty_fields_array_removes_every_field_and_keeps_form_settings(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create([
            'event_id' => $event->id,
            'title' => 'Keep My Title',
            'metadata' => [
                'purpose' => 'registration',
                'registration_mode' => 'single',
                'sections' => [['id' => 'section-1', 'title' => 'Bagian 1']],
            ],
            'banner_url' => 'form-banners/keep.jpg',
            'banner_caption' => 'Keep caption',
        ]);

        foreach (['a', 'b'] as $index => $name) {
            FormField::factory()->create([
                'form_id' => $form->id,
                'name' => $name,
                'label' => strtoupper($name),
                'input_type' => 'input',
                'order' => $index + 1,
                'metadata' => ['type' => 'text', 'rules' => []],
            ]);
        }

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), ['fields' => []])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertSame(0, FormField::query()->where('form_id', $form->id)->count());
        $this->assertSame(2, FormField::onlyTrashed()->where('form_id', $form->id)->count());

        $form->refresh();
        $this->assertSame('Keep My Title', $form->title);
        $this->assertSame('registration', $form->metadata['purpose'] ?? null);
        $this->assertSame('single', $form->metadata['registration_mode'] ?? null);
        $this->assertSame(
            [['id' => 'section-1', 'title' => 'Bagian 1']],
            $form->metadata['sections'] ?? null,
        );
        $this->assertSame('form-banners/keep.jpg', $form->banner_url);
        $this->assertSame('Keep caption', $form->banner_caption);
    }

    public function test_changing_purpose_from_d_kelas_to_registration_removes_the_system_field(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create([
            'event_id' => $event->id,
            'metadata' => ['purpose' => 'd_kelas', 'registration_mode' => 'single'],
        ]);
        $systemField = app(DuCourseFieldService::class)->ensure($form);

        $this->actingAs($admin)
            ->put($this->formUpdatePath($event, $form), $this->settingsPayload($form, 'registration', [
                $this->inputFieldRow('nama', 'Nama'),
            ]))
            ->assertRedirect(route('dashboard.events.forms.show', ['event' => $event, 'form' => $form]))
            ->assertSessionHasNoErrors();

        $form->refresh();
        $this->assertSame('registration', $form->metadata['purpose']);
        $this->assertSame(0, $form->formFields()->where('name', 'du_course_uid')->count());
        $this->assertSoftDeleted('form_fields', ['id' => $systemField->id]);
        $this->assertSame(1, $form->formFields()->count());
    }

    public function test_changing_purpose_to_d_kelas_creates_and_forces_the_system_field(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create([
            'event_id' => $event->id,
            'metadata' => ['purpose' => 'registration', 'registration_mode' => 'single'],
        ]);
        FormField::factory()->create([
            'form_id' => $form->id,
            'name' => 'nama',
            'label' => 'Nama',
            'input_type' => 'input',
            'order' => 1,
            'metadata' => ['type' => 'text', 'rules' => []],
        ]);
        $existing = $form->formFields()->where('name', 'nama')->firstOrFail();

        // Baris field sistem tidak dikirim klien: server harus membuat dan mempertahankannya.
        $this->actingAs($admin)
            ->put($this->formUpdatePath($event, $form), $this->settingsPayload($form, 'd_kelas', [
                $this->inputFieldRow('nama', 'Nama', $existing->id),
            ]))
            ->assertRedirect(route('dashboard.events.forms.show', ['event' => $event, 'form' => $form]))
            ->assertSessionHasNoErrors();

        $form->refresh();
        $this->assertSame('d_kelas', $form->metadata['purpose']);

        $systemField = $form->formFields()->where('name', 'du_course_uid')->firstOrFail();
        $this->assertSame('selectInput', $systemField->input_type);
        $this->assertTrue($systemField->metadata['system']);
        $this->assertTrue($systemField->metadata['locked']);
        $this->assertSame('du_catalog', $systemField->metadata['options_source']);
        $this->assertTrue($systemField->metadata['rules']['required']);
        $this->assertSame(1, $form->formFields()->where('name', 'nama')->count());
    }

    public function test_returning_to_d_kelas_after_leaving_accepts_a_new_client_system_field_id(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create([
            'event_id' => $event->id,
            'metadata' => ['purpose' => 'd_kelas', 'registration_mode' => 'single'],
        ]);
        $systemField = app(DuCourseFieldService::class)->ensure($form);

        $this->actingAs($admin)
            ->put($this->formUpdatePath($event, $form), $this->settingsPayload($form, 'registration', [
                $this->inputFieldRow('nama', 'Nama'),
            ]))
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->put($this->formUpdatePath($event, $form), $this->settingsPayload($form, 'd_kelas', [
                [
                    'id' => (string) Str::uuid(),
                    'label' => 'Kelas',
                    'description' => null,
                    'type' => 'select',
                    'name' => 'du_course_uid',
                    'order' => 0,
                    'metadata' => [
                        'system' => true,
                        'locked' => true,
                        'options_source' => 'du_catalog',
                        'duplicatable' => true,
                        'is_multiple' => false,
                        'rules' => ['required' => true],
                    ],
                ],
            ]))
            ->assertSessionHasNoErrors();

        $form->refresh();
        $this->assertSame('d_kelas', $form->metadata['purpose']);
        $this->assertSame(1, $form->formFields()->where('name', 'du_course_uid')->count());
        $this->assertSame($systemField->id, $form->formFields()->where('name', 'du_course_uid')->value('id'));
    }

    public function test_ensure_heals_duplicate_live_d_kelas_system_rows(): void
    {
        $form = Form::factory()->create([
            'metadata' => ['purpose' => 'd_kelas', 'registration_mode' => 'single'],
        ]);
        $system = app(DuCourseFieldService::class)->ensure($form);
        $duplicate = FormField::factory()->create([
            'form_id' => $form->id,
            'name' => 'du_course_uid',
            'label' => 'Kelas',
            'input_type' => 'selectInput',
            'order' => 1,
            'metadata' => ['rules' => ['required' => true], 'is_multiple' => false],
        ]);

        app(DuCourseFieldService::class)->ensure($form);

        $this->assertSame(1, $form->formFields()->where('name', 'du_course_uid')->count());
        $this->assertSame($system->id, $form->formFields()->where('name', 'du_course_uid')->value('id'));
        $this->assertSoftDeleted('form_fields', ['id' => $duplicate->id]);
    }

    public function test_field_channel_collapses_duplicate_d_kelas_system_rows_and_strips_it_when_purpose_changes(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create([
            'event_id' => $event->id,
            'metadata' => ['purpose' => 'd_kelas', 'registration_mode' => 'single'],
        ]);
        $system = app(DuCourseFieldService::class)->ensure($form);

        $duplicate = FormField::factory()->create([
            'form_id' => $form->id,
            'name' => 'du_course_uid',
            'label' => 'Kelas',
            'input_type' => 'selectInput',
            'order' => 1,
            'metadata' => ['rules' => ['required' => true], 'is_multiple' => false],
        ]);

        $row = static fn (string $id): array => [
            'id' => $id,
            'label' => 'Kelas',
            'description' => null,
            'type' => 'select',
            'name' => 'du_course_uid',
            'order' => 0,
            'metadata' => [
                'system' => true,
                'locked' => true,
                'options_source' => 'du_catalog',
                'duplicatable' => true,
                'is_multiple' => false,
                'rules' => ['required' => true],
            ],
        ];

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [$row((string) Str::uuid())],
            ])
            ->assertOk();

        $this->assertSame(1, $form->formFields()->where('name', 'du_course_uid')->count());
        $this->assertSoftDeleted('form_fields', ['id' => $duplicate->id]);

        $form->update(['metadata' => ['purpose' => 'registration', 'registration_mode' => 'single']]);

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [$row($system->id)],
            ])
            ->assertOk();

        $this->assertSame(0, $form->formFields()->where('name', 'du_course_uid')->count());
        $this->assertSoftDeleted('form_fields', ['id' => $system->id]);
    }

    public function test_fields_key_must_be_present_even_though_it_may_be_empty(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);
        FormField::factory()->create([
            'form_id' => $form->id,
            'name' => 'kept',
            'label' => 'Kept',
            'input_type' => 'input',
            'order' => 1,
            'metadata' => ['type' => 'text', 'rules' => []],
        ]);

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fields']);

        $this->assertSame(1, FormField::query()->where('form_id', $form->id)->count());
    }

    public function test_empty_fields_array_still_validates_each_row_and_rejects_malformed_rows(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);
        FormField::factory()->create([
            'form_id' => $form->id,
            'name' => 'kept',
            'label' => 'Kept',
            'input_type' => 'input',
            'order' => 1,
            'metadata' => ['type' => 'text', 'rules' => []],
        ]);

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [[
                    'label' => '',
                    'name' => '',
                    'type' => 'not-a-type',
                    'order' => -1,
                    'metadata' => 'not-an-array',
                ]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'fields.0.label',
                'fields.0.name',
                'fields.0.type',
                'fields.0.order',
                'fields.0.metadata',
            ]);

        $this->assertSame(1, FormField::query()->where('form_id', $form->id)->count());
    }

    public function test_snapshot_with_many_fields_is_saved_with_bounded_query_count(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);

        $fields = [];
        for ($index = 1; $index <= 250; $index++) {
            $fields[] = [
                'id' => (string) Str::uuid(),
                'label' => "Field {$index}",
                'type' => 'input',
                'name' => "field_{$index}",
                'order' => $index,
                'metadata' => ['type' => 'text', 'placeholder' => '', 'rules' => []],
            ];
        }

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), ['fields' => $fields])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertSame(250, FormField::query()->where('form_id', $form->id)->count());
        $this->assertSame(1, FormField::query()->where('form_id', $form->id)->where('order', 250)->count());
        $this->assertLessThan(
            60,
            $queryCount,
            "menyimpan 250 field tidak boleh memakai query per baris (terpakai {$queryCount} query)"
        );
    }

    public function test_snapshot_above_field_limit_is_rejected_with_validation_error(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);

        $fields = [];
        for ($index = 1; $index <= FormFieldsRequestValidation::MAX_FIELDS + 1; $index++) {
            $fields[] = [
                'label' => "Field {$index}",
                'type' => 'input',
                'name' => "field_{$index}",
                'order' => $index,
                'metadata' => ['type' => 'text', 'rules' => []],
            ];
        }

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), ['fields' => $fields])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['fields']);

        $this->assertSame(0, FormField::query()->where('form_id', $form->id)->count());
    }

    public function test_resending_soft_deleted_field_restores_it_instead_of_failing(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = Event::factory()->create();
        $form = Form::factory()->create(['event_id' => $event->id]);
        $fieldId = (string) Str::uuid();

        $field = [
            'id' => $fieldId,
            'label' => 'Nama',
            'type' => 'input',
            'name' => 'nama',
            'order' => 1,
            'metadata' => ['type' => 'text', 'rules' => []],
        ];

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), ['fields' => [$field]])
            ->assertOk();

        FormField::query()->whereKey($fieldId)->firstOrFail()->delete();
        $this->assertSoftDeleted('form_fields', ['id' => $fieldId]);

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), ['fields' => [$field]])
            ->assertOk();

        $this->assertNotSoftDeleted('form_fields', ['id' => $fieldId]);
        $this->assertSame(1, FormField::query()->where('form_id', $form->id)->count());
    }

    private function fieldSavePath(Event $event, Form $form): string
    {
        return route('dashboard.events.forms.fields', [
            'event' => $event,
            'form' => $form,
        ], false);
    }

    private function formUpdatePath(Event $event, Form $form): string
    {
        return route('dashboard.events.forms.update', [
            'event' => $event,
            'form' => $form,
        ], false);
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function settingsPayload(Form $form, string $purpose, array $fields): array
    {
        return [
            'title' => $form->title,
            'description' => $form->description,
            'closed_at' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'visible_for' => ['public'],
            'banner_url' => null,
            'banner_caption' => null,
            'metadata' => ['purpose' => $purpose, 'registration_mode' => 'single'],
            'fields' => $fields,
        ];
    }

    /** @return array<string, mixed> */
    private function inputFieldRow(string $name, string $label, ?string $id = null): array
    {
        return [
            'id' => $id ?? (string) Str::uuid(),
            'label' => $label,
            'description' => null,
            'type' => 'input',
            'name' => $name,
            'order' => 1,
            'metadata' => ['type' => 'text', 'rules' => []],
        ];
    }
}
