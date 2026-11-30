<?php

namespace Tests\Feature\Forms;

use App\Enums\EventFormVisibility;
use App\Enums\EventStatus;
use App\Enums\FormStatus;
use App\Models\Event;
use App\Models\Form;
use App\Models\User;
use App\Services\Form\FormFieldSnapshotSync;
use App\Services\Form\FormWriteService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Satu jalur tulis: settings dan fields lewat FormWriteService, status hanya lewat
 * publish/unpublish, dan snapshot field hanya ditulis sekali per request.
 */
class FormWriteServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function organizer(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    /** @return array{0: User, 1: Event, 2: Form} */
    private function formContext(): array
    {
        $admin = $this->organizer();
        $event = Event::factory()->create([
            'created_by' => $admin->id,
            'status' => EventStatus::Published,
        ]);
        $form = Form::factory()->create([
            'event_id' => $event->id,
            'created_by' => $admin->id,
            'status' => FormStatus::Draft,
            'title' => 'Judul awal',
            'description' => 'Deskripsi awal',
            'closed_at' => now()->addDays(7),
            'visible_for' => [EventFormVisibility::Public->value],
            'metadata' => ['purpose' => 'registration', 'registration_mode' => 'single'],
        ]);

        return [$admin, $event, $form];
    }

    /** @return array<string, mixed> */
    private function fieldRow(string $name = 'full_name', int $order = 1): array
    {
        return [
            'id' => (string) Str::uuid(),
            'label' => 'Name',
            'type' => 'input',
            'name' => $name,
            'order' => $order,
            'metadata' => ['type' => 'text', 'rules' => []],
            'is_append' => false,
        ];
    }

    public function test_settings_and_fields_are_persisted_in_one_request_with_one_field_write(): void
    {
        [$admin, $event, $form] = $this->formContext();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($admin)->put(
            route('dashboard.events.forms.update', ['event' => $event, 'form' => $form], false),
            [
                'title' => 'Judul baru',
                'description' => 'Deskripsi baru',
                'closed_at' => now()->addDays(10)->format('Y-m-d\TH:i'),
                'visible_for' => [EventFormVisibility::Public->value],
                'metadata' => ['purpose' => 'registration', 'registration_mode' => 'single'],
                'fields' => [$this->fieldRow()],
            ],
        )->assertRedirect(route('dashboard.events.forms.show', ['event' => $event, 'form' => $form]));

        $fieldWrites = collect(DB::getQueryLog())
            ->filter(fn (array $entry): bool => preg_match('/\b(insert|update|delete)\b.*"form_fields"/i', $entry['query']) === 1)
            ->count();
        DB::disableQueryLog();

        $form->refresh();
        $this->assertSame('Judul baru', $form->title);
        $this->assertSame('Name', $form->formFields()->sole()->label);
        $this->assertSame(1, $fieldWrites);
    }

    public function test_soft_deleted_field_is_restored_when_resent_with_the_same_id(): void
    {
        [, , $form] = $this->formContext();
        $sync = app(FormFieldSnapshotSync::class);
        $row = $this->fieldRow();

        $sync->sync($form->id, [$row]);
        $sync->sync($form->id, []);
        $this->assertSame(0, $form->formFields()->count());

        $sync->sync($form->id, [$row]);

        $restored = $form->formFields()->sole();
        $this->assertSame($row['id'], $restored->id);
        $this->assertSame('Name', $restored->label);
    }

    public function test_publish_and_unpublish_only_change_status(): void
    {
        [, , $form] = $this->formContext();
        $service = app(FormWriteService::class);

        $service->publish($form);
        $this->assertSame(FormStatus::Published, $form->refresh()->status);
        $this->assertSame('Judul awal', $form->title);

        $service->unpublish($form);
        $this->assertSame(FormStatus::Draft, $form->refresh()->status);
        $this->assertSame('Judul awal', $form->title);
    }
}
