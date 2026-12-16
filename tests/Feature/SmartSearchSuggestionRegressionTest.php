<?php

namespace Tests\Feature;

use App\Contracts\SearchEngine;
use App\Enums\ListingStatus;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\ListingAttributeValue;
use App\Models\PhoneModel;
use App\Models\User;
use App\Services\SearchIntentApplier;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SmartSearchSuggestionRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_broad_searches_and_exact_models_lead_with_public_models(): void
    {
        $pro = $this->listing('iPhone 17 Pro', 256, 'ZA/A', 90);
        $max = $this->listing('iPhone 17 Pro Max', 256, 'ZA/A', 95);
        $this->listing('iPhone 15 Pro', 128, 'CH', 85);

        foreach (['آیفون', 'iphone', 'اپل', 'apple'] as $term) {
            $response = $this->getJson(route('listings.search.suggestions', ['q' => $term]))->assertOk();
            $this->assertContains($pro->phone_model_id, collect($response->json('models'))->pluck('id')->all());
            $this->assertContains($max->phone_model_id, collect($response->json('models'))->pluck('id')->all());
            $response->assertJsonPath('facets', []);
        }

        $models = $this->getJson(route('listings.search.suggestions', ['q' => 'iphone 17 pro']))
            ->assertOk()->json('models');
        $this->assertSame($pro->phone_model_id, $models[0]['id']);
        $this->assertContains($max->phone_model_id, collect($models)->pluck('id')->all());

        foreach (['هفده پرو', 'هیفده پرو', '۱۷ پرو'] as $term) {
            $persianModels = $this->getJson(route('listings.search.suggestions', ['q' => $term]))
                ->assertOk()->json('models');
            $this->assertEqualsCanonicalizing(
                [$pro->phone_model_id, $max->phone_model_id],
                collect($persianModels)->pluck('id')->all(),
            );
        }

        $facets = $this->getJson(route('listings.search.suggestions', ['q' => 'iphone 17 pro max']))
            ->assertOk()->json('facets');
        $this->assertNotContains('battery_health', collect($facets)->pluck('slug')->all());
    }

    public function test_unordered_features_filter_real_listings_and_short_part_numbers(): void
    {
        $matching = $this->listing('iPhone 15 Pro Max', 256, 'ZA/A', 90);
        $this->listing('iPhone 14 Pro Max', 128, 'CH', 95);
        $this->listing('iPhone 15 Pro', 256, 'CH', 85);
        $engine = app(SearchEngine::class);
        $applier = app(SearchIntentApplier::class);

        foreach (['za 15 pro', '15 pro ZA/A'] as $term) {
            $intent = $engine->interpret($term);
            $this->assertNotNull($intent);
            $this->assertSame([$matching->id], $applier->apply(Listing::query()->published(), $intent)->pluck('id')->all());
        }

        $models = $this->getJson(route('listings.search.suggestions', ['q' => 'پرو مکس ۲۵۶']))
            ->assertOk()->json('models');
        $this->assertSame([$matching->phone_model_id], collect($models)->pluck('id')->all());
        $this->assertSame(1, $models[0]['count']);
        $this->assertStringContainsString('256', $models[0]['search_term']);

        $selected = $this->getJson(route('listings.search.suggestions', [
            'q' => 'پرو مکس ۲۵۶', 'model_id' => $matching->phone_model_id,
        ]))->assertOk()->json('models');
        $this->assertSame([$matching->phone_model_id], collect($selected)->pluck('id')->all());

        $battery = Attribute::query()->where('slug', 'battery_health')->firstOrFail();
        $this->assertArrayNotHasKey($battery->id, $engine->interpret('iphone 15 pro max 90')?->attributeFilters ?? []);
        $this->assertSame('90', (string) $engine->interpret('iphone 15 pro max 90%')->attributeFilters[$battery->id]);
        $this->assertSame('90', (string) $engine->interpret('iphone 15 pro max battery 90')->attributeFilters[$battery->id]);
    }

    public function test_home_search_renders_models_before_attribute_facets(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();
        $models = strpos($html, 'home-model-');
        $facets = strpos($html, 'search-facet-');

        $this->assertNotFalse($models);
        $this->assertNotFalse($facets);
        $this->assertLessThan($facets, $models);
        $this->assertStringContainsString('min-w-0 flex-1 truncate py-1 text-right text-sm font-bold text-neutral', $html);
        $this->assertStringContainsString('completeSelectedModelSearch()', $html);
        $this->assertStringContainsString('handleSearchBackspace($event)', $html);
    }

    public function test_selected_model_facets_prioritize_storage_color_then_part_number(): void
    {
        $listing = $this->listing('iPhone 18 Pro', 256, 'ZA/A', 90);
        $model = PhoneModel::query()->findOrFail($listing->phone_model_id);
        $color = Attribute::query()->where('slug', 'color')->firstOrFail();
        $model->attributes()->syncWithoutDetaching([
            $color->id => ['is_required' => false, 'sort_order' => 999],
        ]);
        ListingAttributeValue::query()->create([
            'listing_id' => $listing->id,
            'attribute_id' => $color->id,
            'value_string' => 'Silver',
        ]);

        $facets = $this->getJson(route('listings.search.suggestions', [
            'q' => 'iPhone 18 Pro',
            'model_id' => $model->id,
        ]))->assertOk()->json('facets');

        $this->assertSame(
            ['storage', 'color', 'part_number'],
            collect($facets)->pluck('slug')->take(3)->all(),
        );
    }

    private function listing(string $name, int $storage, string $part, int $battery): Listing
    {
        $model = PhoneModel::query()->where('name_en', $name)->firstOrFail();
        $brand = Brand::query()->where('name_en', 'Apple')->firstOrFail();
        $partAttribute = Attribute::query()->firstOrCreate(['slug' => 'part_number'], [
            'name' => 'پارت نامبر', 'type' => 'select', 'options' => ['ZA/A', 'CH'],
            'is_active' => true, 'is_filterable' => true, 'sort_order' => 100,
        ]);
        $model->attributes()->syncWithoutDetaching([$partAttribute->id => ['is_required' => false, 'sort_order' => 100]]);
        $listing = Listing::query()->create([
            'user_id' => User::factory()->create()->id, 'brand_id' => $brand->id,
            'phone_model_id' => $model->id, 'title' => $name, 'slug' => Str::uuid()->toString(),
            'price' => 10000000, 'status' => ListingStatus::Approved, 'published_at' => now(),
        ]);
        foreach (['storage' => $storage, 'battery_health' => $battery, 'part_number' => $part] as $slug => $value) {
            $attribute = Attribute::query()->where('slug', $slug)->firstOrFail();
            ListingAttributeValue::query()->create([
                'listing_id' => $listing->id, 'attribute_id' => $attribute->id,
                is_int($value) ? 'value_integer' : 'value_string' => $value,
            ]);
        }

        return $listing;
    }
}
