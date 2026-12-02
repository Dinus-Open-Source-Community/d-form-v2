<?php

namespace Tests\Feature\Forms;

use App\Enums\EventStatus;
use App\Enums\FormStatus;
use App\Http\Requests\StoreEventFormRequest;
use App\Http\Requests\UpdateEventFormRequest;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormField;
use App\Models\User;
use App\Support\Forms\FormHeaderRules;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Wizard store dan storeDraft menghasilkan bentuk form draf yang sama; show dan
 * draft memakai serializer field yang sama.
 */
class FormProvisionerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function organizer(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_wizard_store_and_store_draft_provision_the_same_draft_form(): void
    {
        Storage::fake('public');
        $admin = $this->organizer();

        $this->actingAs($admin)->post(
            route('dashboard.events.store'),
            [
                'title' => 'Wizard Draft Shape',
                'location' => 'Campus Hall',
                'description' => 'A full description for the event.',
                'registration_start' => now()->startOfDay()->toDateString(),
                'registration_end' => now()->addDays(3)->endOfDay()->toDateString(),
                'start_date' => now()->addDays(10)->startOfDay()->toDateString(),
                'end_date' => now()->addDays(11)->startOfDay()->toDateString(),
                'quota' => 100,
                'price' => '5000',
                'session' => 'general',
                'category' => 'rkt',
                'banner' => UploadedFile::fake()->image('banner.jpg', 1200, 675),
                'publish' => false,
            ],
            ['Accept' => 'application/json'],
        )->assertOk();

        $wizardEvent = Event::query()->where('title', 'Wizard Draft Shape')->firstOrFail();
        $wizardForm = $wizardEvent->forms()->sole();

        $ownedEvent = Event::factory()->create([
            'created_by' => $admin->id,
            'status' => EventStatus::Draft,
        ]);
        $this->actingAs($admin)
            ->postJson(route('dashboard.events.forms.draft', ['event' => $ownedEvent], false), [
                'purpose' => 'registration',
                'mode' => 'single',
            ])
            ->assertOk();

        $draftForm = $ownedEvent->forms()->sole();

        foreach ([$wizardForm, $draftForm] as $form) {
            $this->assertSame(FormStatus::Draft, $form->status);
            $this->assertSame($admin->id, (string) $form->created_by);
            $this->assertSame(['public'], $form->visible_for->map->value->all());
            $this->assertNull($form->banner_url);
            $this->assertSame('registration', $form->metadata['purpose']);
            $this->assertSame('single', $form->metadata['registration_mode']);
        }
    }

    public function test_show_and_draft_payload_share_the_same_field_shape(): void
    {
        $admin = $this->organizer();
        $event = Event::factory()->create(['created_by' => $admin->id, 'status' => EventStatus::Published]);
        $form = Form::factory()->create([
            'event_id' => $event->id,
            'created_by' => $admin->id,
            'status' => FormStatus::Draft,
            'metadata' => ['purpose' => 'registration', 'registration_mode' => 'single'],
        ]);
        FormField::factory()->create([
            'form_id' => $form->id,
            'name' => 'full_name',
            'label' => 'Nama',
            'order' => 1,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('dashboard.events.forms.show', ['event' => $event, 'form' => $form]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Events/Forms/Show')
                ->has('fields', 1));

        $draft = $this->actingAs($admin)
            ->postJson(route('dashboard.events.forms.draft', ['event' => $event], false))
            ->assertOk()
            ->json();

        $showProps = $response->viewData('page')['props'];
        $this->assertSame(array_keys($showProps['fields'][0]), array_keys($draft['fields'][0]));
    }

    public function test_header_rules_and_messages_come_from_one_source(): void
    {
        $storeRules = (new StoreEventFormRequest())->rules();
        $updateRules = (new UpdateEventFormRequest())->rules();

        $this->assertSame(FormHeaderRules::rules(partial: false)['title'], $storeRules['title']);
        $this->assertStringContainsString('max:' . FormHeaderRules::TITLE_MAX, $updateRules['title']);
        $this->assertSame(
            FormHeaderRules::messages()['title.max'],
            (new StoreEventFormRequest())->messages()['title.max'],
        );
    }
}
