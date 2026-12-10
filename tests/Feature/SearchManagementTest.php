<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Brand;
use App\Models\BrandListingWizardStep;
use App\Models\PhoneModel;
use App\Models\SearchSynonym;
use App\Models\User;
use App\Services\SystemOptions;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_choose_a_synonym_attribute_and_edit_the_synonym(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $color = Attribute::query()->where('slug', 'color')->firstOrFail();
        $synonym = SearchSynonym::query()->create([
            'term' => 'طلایی', 'synonym' => 'gold', 'language' => 'en',
            'target_type' => 'attribute_value', 'attribute_id' => $color->id,
            'attribute_value' => 'طلایی', 'is_active' => true, 'priority' => 10,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.search.index'))
            ->assertOk()
            ->assertSee('name="attribute_id"', false)
            ->assertSee('ویرایش مترادف')
            ->assertSee(route('admin.search.synonyms.update', $synonym), false);

        $this->actingAs($admin)
            ->patch(route('admin.search.synonyms.update', $synonym), [
                'term' => 'طلایی', 'synonym' => 'Gold', 'language' => 'en',
                'target_type' => 'attribute_value', 'attribute_id' => $color->id,
                'attribute_value' => 'طلایی', 'priority' => 20, 'is_active' => 1,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('search_synonyms', [
            'id' => $synonym->id, 'synonym' => 'Gold', 'attribute_id' => $color->id,
            'attribute_value' => 'طلایی', 'priority' => 20, 'is_active' => true,
        ]);
    }

    public function test_admin_can_open_search_management_and_save_global_setting(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.search.index'))
            ->assertOk()
            ->assertSee('مدیریت جستجوی هوشمند');

        $this->actingAs($admin)
            ->patch(route('admin.search.settings.update'), [])
            ->assertRedirect();

        $this->assertDatabaseHas('options', ['key' => 'search_wizard_enabled', 'value' => '0']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-search-wizard-enabled="0"', false)
            ->assertSee('open && selectedModelId && searchWizardEnabled', false);

        $this->get(route('listings.index'))
            ->assertOk()
            ->assertSee('data-search-wizard-enabled="0"', false)
            ->assertSee('open && selectedModelId && searchWizardEnabled', false);
    }

    public function test_admin_can_define_independent_stage_alias_and_conditional_constraint(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $brand = Brand::where('name_en', 'Apple')->firstOrFail();
        $model = PhoneModel::where('name_en', 'iPhone 13 Pro Max')->firstOrFail();
        $storage = Attribute::where('slug', 'storage')->firstOrFail();
        $color = Attribute::where('slug', 'color')->firstOrFail();
        $parent = $brand->wizardSteps()->create([
            'step_type' => 'attribute', 'attribute_id' => $storage->id, 'display_type' => 'buttons',
            'is_required' => false, 'is_active' => true, 'is_independent' => true,
            'next_action' => 'continue', 'sort_order' => 3, 'priority' => 3,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.brands.wizard-steps.store', $brand), [
                'step_type' => 'attribute', 'attribute_id' => $color->id, 'display_type' => 'buttons',
                'is_required' => 0, 'is_active' => 1, 'is_independent' => 0,
                'parent_step_id' => $parent->id, 'next_action' => 'complete', 'sort_order' => 4, 'priority' => 4,
            ])
            ->assertRedirect();

        $child = $brand->wizardSteps()->where('attribute_id', $color->id)->firstOrFail();
        $this->assertTrue($child->refresh()->parent_step_id === $parent->id);
        $this->assertFalse((bool) $child->is_independent);
        $this->assertSame('complete', $child->next_action);

        $this->actingAs($admin)
            ->post(route('admin.search.aliases.store'), [
                'term' => 'samsong', 'replacement' => 'Samsung', 'language' => 'en',
                'target_type' => 'brand', 'priority' => 10, 'is_active' => 1,
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('search_aliases', ['term' => 'samsong', 'replacement' => 'Samsung']);

        $this->actingAs($admin)
            ->post(route('admin.search.constraints.store'), [
                'source_step_id' => $parent->id, 'target_step_id' => $child->id,
                'source_value' => '256', 'allowed_values' => 'آبی، مشکی',
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('search_step_constraints', [
            'source_step_id' => $parent->id, 'target_step_id' => $child->id, 'source_value' => '256',
        ]);

        $this->getJson(route('listings.wizard.config', [$brand, 'model_id' => $model->id]))
            ->assertOk()
            ->assertJsonFragment(['independent' => true])
            ->assertJsonFragment(['next_action' => 'complete']);

        app(SystemOptions::class)->set('search_wizard_enabled', false, 'integer');

        $this->getJson(route('listings.wizard.config', [$brand, 'model_id' => $model->id]))
            ->assertOk()
            ->assertJsonFragment(['independent' => true])
            ->assertJsonFragment(['next_action' => 'complete']);
    }
}
