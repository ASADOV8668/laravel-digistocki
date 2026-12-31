<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttributeOptionLabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_persian_labels_for_color_options_without_changing_canonical_values(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create()->forceFill(['role' => 'admin']);
        $admin->save();
        $color = Attribute::query()->where('slug', 'color')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.attributes.index'))
            ->assertOk()
            ->assertSee('نام فارسی هر رنگ')
            ->assertSee('option_labels[0]');

        $this->actingAs($admin)->patch(route('admin.attributes.update', $color), [
            'name' => $color->name,
            'type' => 'select',
            'options' => 'Space Black, Sky Blue',
            'option_keys' => ['Space Black', 'Sky Blue'],
            'option_labels' => ['مشکی فضایی', 'آبی آسمانی'],
            'visibility_rule' => 'all',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $color->refresh();

        $this->assertSame(['Space Black', 'Sky Blue'], $color->options);
        $this->assertSame(['Space Black' => 'مشکی فضایی', 'Sky Blue' => 'آبی آسمانی'], $color->option_labels);
        $this->assertSame('آبی آسمانی', $color->optionLabel('Sky Blue'));
        $this->assertSame('Unknown Color', $color->optionLabel('Unknown Color'));
    }

    public function test_color_label_data_migration_populates_translations_and_preserves_admin_edits(): void
    {
        $this->seed(CatalogSeeder::class);
        $color = Attribute::query()->where('slug', 'color')->firstOrFail();
        $color->update([
            'options' => ['Coral', 'Burgundy', 'Space Black', 'Graphite'],
            'option_labels' => ['Graphite' => 'خاکستری گرافیتی'],
        ]);

        $migration = require database_path('migrations/2026_12_31_000100_populate_persian_color_option_labels.php');
        $migration->up();
        $color->refresh();

        $this->assertSame('مرجانی', $color->option_labels['Coral']);
        $this->assertSame('زرشکی', $color->option_labels['Burgundy']);
        $this->assertSame('مشکی فضایی', $color->option_labels['Space Black']);
        $this->assertSame('خاکستری گرافیتی', $color->option_labels['Graphite']);
        $this->assertSame(['Coral', 'Burgundy', 'Space Black', 'Graphite'], $color->options);
    }
}
