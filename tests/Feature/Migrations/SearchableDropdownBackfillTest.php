<?php

namespace Tests\Feature\Migrations;

use App\Models\Form;
use App\Models\FormField;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SearchableDropdownBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_processes_fields_across_chunk_boundaries(): void
    {
        $form = Form::factory()->create();
        $fields = [];
        $metadata = json_encode([
            'builderType' => 'dropdown',
            'is_multiple' => false,
            'rules' => ['in' => 'Alpha,Beta'],
        ], JSON_THROW_ON_ERROR);

        for ($index = 0; $index < 501; $index++) {
            $fields[] = [
                'id' => (string) Str::uuid(),
                'input_type' => 'selectInput',
                'label' => "Dropdown {$index}",
                'description' => null,
                'name' => "dropdown_{$index}",
                'metadata' => $metadata,
                'form_id' => $form->id,
                'order' => $index,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk($fields, 100) as $fieldBatch) {
            DB::table('form_fields')->insert($fieldBatch);
        }

        $this->backfillMigration()->up();

        $searchableCount = FormField::query()
            ->where('form_id', $form->id)
            ->get()
            ->filter(fn (FormField $field): bool => $field->metadata->get('searchable') === true)
            ->count();

        $this->assertSame(501, $searchableCount);
    }

    public function test_backfill_adds_stable_ids_only_to_static_single_select_dropdowns_and_can_be_reversed(): void
    {
        $form = Form::factory()->create();
        $legacy = FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'selectInput',
            'metadata' => [
                'builderType' => 'dropdown',
                'is_multiple' => false,
                'searchable' => false,
                'rules' => ['in' => 'Alpha,Beta'],
            ],
        ]);
        $existing = FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'selectInput',
            'metadata' => [
                'builderType' => 'dropdown',
                'is_multiple' => false,
                'searchable' => false,
                'optionChoices' => [['id' => 'stable-id', 'label' => 'Existing']],
            ],
        ]);
        $dynamic = FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'selectInput',
            'name' => 'du_course_uid',
            'metadata' => [
                'builderType' => 'dropdown',
                'options_source' => 'du_catalog',
            ],
        ]);
        $multiple = FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'selectInput',
            'metadata' => [
                'builderType' => 'dropdown',
                'is_multiple' => true,
                'rules' => ['in' => 'One,Two'],
            ],
        ]);
        $empty = FormField::factory()->create([
            'form_id' => $form->id,
            'input_type' => 'selectInput',
            'metadata' => ['builderType' => 'dropdown', 'rules' => ['in' => '']],
        ]);

        $migration = $this->backfillMigration();
        $migration->up();

        $legacyMetadata = $legacy->fresh()->metadata;
        $legacyChoices = $legacyMetadata->get('optionChoices');
        $this->assertTrue($legacyMetadata->get('searchable'));
        $this->assertIsArray($legacyChoices);
        $this->assertSame(['Alpha', 'Beta'], array_column($legacyChoices, 'label'));
        $this->assertNotSame($legacyChoices[0]['id'], $legacyChoices[1]['id']);
        $this->assertTrue($legacyMetadata->get('_searchable_backfill_v1'));

        $migration->up();
        $this->assertSame($legacyChoices, $legacy->fresh()->metadata->get('optionChoices'));

        $existingMetadata = $existing->fresh()->metadata;
        $this->assertSame('stable-id', $existingMetadata->get('optionChoices')[0]['id']);
        $this->assertTrue($existingMetadata->get('searchable'));

        $this->assertFalse($dynamic->fresh()->metadata->get('searchable', false));
        $this->assertFalse($multiple->fresh()->metadata->get('searchable', false));
        $this->assertFalse($empty->fresh()->metadata->get('searchable', false));

        $migration->down();

        $rolledBackMetadata = $legacy->fresh()->metadata;
        $this->assertFalse($rolledBackMetadata->get('searchable'));
        $this->assertFalse($rolledBackMetadata->has('_searchable_backfill_v1'));
        $this->assertSame($legacyChoices, $rolledBackMetadata->get('optionChoices'));
    }

    private function backfillMigration(): Migration
    {
        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_12_02_000001_backfill_searchable_dropdown_metadata.php');

        return $migration;
    }
}
