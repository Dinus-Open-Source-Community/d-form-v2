<?php

namespace Tests\Feature\Forms;

use App\Http\Requests\FieldModifyRequest;
use App\Enums\EventFormVisibility;
use App\Enums\EventStatus;
use App\Enums\FormSubmissionMode;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Models\User;
use App\Services\Form\PublicFormFillPayload;
use App\Services\Registration\FormAnswerInputMapper;
use App\Services\Registration\FormSubmissionRules;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsentFieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_builder_saves_consent_policy_metadata_for_checkbox_api_type(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = $this->openEvent();
        $form = Form::factory()->create(['event_id' => $event->id]);
        $metadata = $this->consentMetadata();

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [$this->fieldPayload($metadata)],
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $field = FormField::query()->where('form_id', $form->id)->firstOrFail();
        $this->assertSame('checkbox', $field->input_type);
        $this->assertSame($metadata, $field->metadata->toArray());
    }

    public function test_consent_builder_requires_policy_version_and_text_and_safe_optional_url(): void
    {
        foreach ([
            'missing policy version' => [
                'error' => 'fields.0.metadata.policyVersion',
                'builderType' => 'consent',
                'policyText' => 'Terms of service',
            ],
            'blank policy version' => [
                'error' => 'fields.0.metadata.policyVersion',
                'builderType' => 'consent',
                'policyVersion' => ' ',
                'policyText' => 'Terms of service',
            ],
            'missing policy text' => [
                'error' => 'fields.0.metadata.policyText',
                'builderType' => 'consent',
                'policyVersion' => 'v1',
            ],
            'unsafe policy URL' => [
                'error' => 'fields.0.metadata.policyUrl',
                'builderType' => 'consent',
                'policyVersion' => 'v1',
                'policyText' => 'Terms of service',
                'policyUrl' => 'javascript:alert(1)',
            ],
        ] as $invalidMetadata) {
            $error = $invalidMetadata['error'];
            unset($invalidMetadata['error']);
            $validator = $this->fieldValidator([
                'type' => 'checkbox',
                'metadata' => $invalidMetadata,
            ]);

            $this->assertFalse($validator->passes());
            $this->assertArrayHasKey($error, $validator->errors()->toArray());
        }

        $wrongApiType = $this->fieldValidator([
            'type' => 'input',
            'metadata' => $this->consentMetadata(),
        ]);

        $this->assertFalse($wrongApiType->passes());
        $this->assertArrayHasKey('fields.0.type', $wrongApiType->errors()->toArray());
    }

    public function test_group_forms_require_consent_to_be_configured_per_participant(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $event = $this->openEvent();
        $teamForm = $this->publicForm($event);
        $teamForm->update(['metadata' => ['registration_mode' => 'team', 'team_size' => 2]]);
        $teamField = $this->fieldPayload($this->consentMetadata());

        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $teamForm), ['fields' => [$teamField]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.0.is_append');

        $teamField['is_append'] = true;
        $this->postJson($this->fieldSavePath($event, $teamForm), ['fields' => [$teamField]])
            ->assertOk();

        $bundleForm = $this->publicForm($event);
        $bundleForm->update(['metadata' => ['registration_mode' => 'bundle', 'team_size' => 2]]);
        $bundleField = $this->fieldPayload([...$this->consentMetadata(), 'duplicatable' => false]);

        $this->postJson($this->fieldSavePath($event, $bundleForm), ['fields' => [$bundleField]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fields.0.metadata.duplicatable');

        $bundleField['metadata']['duplicatable'] = true;
        $this->postJson($this->fieldSavePath($event, $bundleForm), ['fields' => [$bundleField]])
            ->assertOk();
    }

    public function test_required_consent_rejects_unchecked_and_structured_client_values(): void
    {
        foreach ([false, null, ['agreed' => true]] as $uncheckedValue) {
            $event = $this->openEvent();
            $form = $this->publicForm($event);
            $this->consentField($form);

            $this->actingAs($this->member())
                ->postJson($this->submitPath($event, $form), ['consent' => $uncheckedValue])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('consent');
        }

        $event = $this->openEvent();
        $form = $this->publicForm($event);
        $this->consentField($form);

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $form), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('consent');

        $this->assertDatabaseCount('form_answers', 0);
    }

    public function test_server_records_consent_time_and_policy_version_from_field_metadata(): void
    {
        $event = $this->openEvent();
        $form = $this->publicForm($event);
        $this->consentField($form);

        $this->actingAs($this->member())
            ->postJson($this->submitPath($event, $form), [
                'consent' => true,
                'agreed_at' => '2000-01-01T00:00:00Z',
                'policyVersion' => 'client-version',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $answer = FormAnswer::query()->where('form_id', $form->id)->firstOrFail();
        $consent = $answer->answers['consent'];

        $this->assertTrue($consent['agreed']);
        $this->assertSame('2026-12-01-v1', $consent['policyVersion']);
        $this->assertNotSame('2000-01-01T00:00:00Z', $consent['agreed_at']);
        $this->assertNotSame('client-version', $consent['policyVersion']);
        $this->assertNotFalse(strtotime($consent['agreed_at']));
    }

    public function test_policy_edits_do_not_rewrite_old_answer_and_current_fill_payload_uses_latest_metadata(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $member = $this->member();
        $event = $this->openEvent();
        $form = $this->publicForm($event);
        $field = $this->consentField($form);

        $this->actingAs($member)
            ->postJson($this->submitPath($event, $form), ['consent' => true])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $answer = FormAnswer::query()->where('form_id', $form->id)->firstOrFail();
        $storedConsent = $answer->answers['consent'];

        $updatedMetadata = [
            ...$this->consentMetadata(),
            'policyText' => 'Updated terms, same version',
        ];
        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [$this->fieldPayload($updatedMetadata, (string) $field->id)],
            ])
            ->assertOk();

        $answer->refresh();
        $this->assertSame($storedConsent, $answer->answers['consent']);

        $currentField = collect(PublicFormFillPayload::fieldsForFill($form->fresh()))
            ->firstWhere('name', 'consent');
        $this->assertSame('2026-12-01-v1', $currentField['metadata']['policyVersion']);
        $this->assertSame('Updated terms, same version', $currentField['metadata']['policyText']);

        $updatedMetadata['policyVersion'] = '2026-12-01-v2';
        $updatedMetadata['policyText'] = 'Updated terms, version two';
        $this->actingAs($admin)
            ->postJson($this->fieldSavePath($event, $form), [
                'fields' => [$this->fieldPayload($updatedMetadata, (string) $field->id)],
            ])
            ->assertOk();

        $currentField = collect(PublicFormFillPayload::fieldsForFill($form->fresh()))
            ->firstWhere('name', 'consent');
        $this->assertSame('2026-12-01-v2', $currentField['metadata']['policyVersion']);
        $this->assertSame('Updated terms, version two', $currentField['metadata']['policyText']);
        $answer->refresh();
        $this->assertSame($storedConsent, $answer->answers['consent']);
    }

    public function test_team_member_records_consent_when_accepting_their_invitation(): void
    {
        Mail::fake();
        $leader = $this->member();
        $teammate = $this->member();
        $event = $this->openEvent();
        $form = $this->publicForm($event);
        $form->update(['metadata' => ['registration_mode' => 'team', 'team_size' => 2]]);
        $this->consentField($form, isAppend: true);

        $this->actingAs($leader)
            ->post($this->submitPath($event, $form), [
                'consent' => true,
                'team_member_emails' => [$teammate->email],
            ])
            ->assertRedirect();

        $memberAnswer = FormAnswer::query()
            ->where('form_id', $form->id)
            ->where('user_id', $teammate->id)
            ->firstOrFail();
        $this->assertArrayNotHasKey('consent', $memberAnswer->answers);

        $this->actingAs($teammate)
            ->post(route('dashboard.user.team-invitations.update', ['token' => $memberAnswer->invitation_token], false), [
                'invitation_decision' => 'accept',
                'consent' => true,
            ])
            ->assertRedirect();

        $memberConsent = $memberAnswer->refresh()->answers['consent'];
        $this->assertTrue($memberConsent['agreed']);
        $this->assertSame('2026-12-01-v1', $memberConsent['policyVersion']);
        $this->assertNotFalse(strtotime($memberConsent['agreed_at']));
    }

    public function test_bundle_participants_must_submit_separate_consent_answers(): void
    {
        $event = $this->openEvent();
        $form = $this->publicForm($event);
        $form->update(['metadata' => ['registration_mode' => 'bundle', 'team_size' => 2]]);
        $field = $this->consentField($form, duplicatable: true);

        $validated = FormSubmissionRules::validate(
            [
                'consent' => true,
                'bundle__consent__0' => true,
            ],
            collect([$field]),
            FormSubmissionMode::Bundle,
            2,
            form: $form,
        );
        $answers = app(FormAnswerInputMapper::class)->map($validated, collect([$field]), $form, 1);

        $this->assertTrue($answers['leader']['consent']['agreed']);
        $this->assertTrue($answers['members'][0]['consent']['agreed']);
        $this->assertSame('2026-12-01-v1', $answers['leader']['consent']['policyVersion']);
        $this->assertSame('2026-12-01-v1', $answers['members'][0]['consent']['policyVersion']);
    }

    private function member(): User
    {
        $member = User::factory()->create();
        $member->assignRole('member');

        return $member;
    }

    private function publicForm(Event $event): Form
    {
        return Form::factory()->create([
            'event_id' => $event->id,
            'visible_for' => [EventFormVisibility::Public->value],
            'closed_at' => now()->addDays(30),
        ]);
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

    private function consentField(Form $form, bool $isAppend = false, bool $duplicatable = false): FormField
    {
        return FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'checkbox',
            'name' => 'consent',
            'label' => 'Terms',
            'order' => 1,
            'is_append' => $isAppend,
            'metadata' => [...$this->consentMetadata(), 'duplicatable' => $duplicatable],
        ]);
    }

    /** @return array<string, mixed> */
    private function consentMetadata(): array
    {
        return [
            'builderType' => 'consent',
            'policyVersion' => '2026-12-01-v1',
            'policyUrl' => 'https://example.test/terms',
            'policyText' => 'I agree to the terms.',
            'rules' => ['required' => true],
        ];
    }

    /** @param array<string, mixed> $metadata
     *  @return array<string, mixed>
     */
    private function fieldPayload(array $metadata, ?string $id = null, bool $isAppend = false): array
    {
        return [
            'id' => $id ?? (string) Str::uuid(),
            'label' => 'Terms',
            'type' => 'checkbox',
            'name' => 'consent',
            'order' => 1,
            'is_append' => $isAppend,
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

    /** @param array{type: string, metadata: array<string, mixed>} $field */
    private function fieldValidator(array $field): \Illuminate\Validation\Validator
    {
        $request = FieldModifyRequest::createFrom(
            Request::create('http://localhost', 'POST', ['fields' => [[
                'label' => 'Terms',
                'type' => $field['type'],
                'name' => 'consent',
                'order' => 1,
                'metadata' => $field['metadata'],
            ]]]),
            new FieldModifyRequest(),
        );
        $validator = Validator::make($request->all(), $request->rules());
        $request->withValidator($validator);

        return $validator;
    }
}
