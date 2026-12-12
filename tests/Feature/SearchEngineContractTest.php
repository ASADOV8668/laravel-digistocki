<?php

namespace Tests\Feature;

use App\Contracts\SearchEngine;
use App\Enums\ListingStatus;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\ListingAttributeValue;
use App\Models\PhoneModel;
use App\Models\SearchSynonym;
use App\Models\SellerStore;
use App\Models\User;
use App\Services\SearchIntentApplier;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SearchEngineContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_mysql_engine_is_resolved_through_the_engine_contract(): void
    {
        $engine = app(SearchEngine::class);

        $this->assertSame('mysql', config('search.engine'));
        $this->assertSame('App\\Services\\MySqlSearchEngine', $engine::class);
    }

    public function test_persian_model_family_and_catalog_attribute_synonyms_become_a_search_intent(): void
    {
        $color = Attribute::query()->where('slug', 'color')->firstOrFail();
        $storage = Attribute::query()->where('slug', 'storage')->firstOrFail();
        SearchSynonym::query()->create([
            'term' => 'طلایی', 'synonym' => 'gold', 'language' => 'en',
            'target_type' => 'attribute_value', 'attribute_id' => $color->id,
            'attribute_value' => 'طلایی', 'is_active' => true, 'priority' => 10,
        ]);

        $engine = app(SearchEngine::class);
        $familyIntent = $engine->interpret('۱۴ پرو');
        $this->assertNotNull($familyIntent);
        $familyNames = PhoneModel::query()->whereIn('id', $familyIntent->modelIds)->pluck('name_en')->all();
        $this->assertContains('iPhone 14 Pro', $familyNames);
        $this->assertContains('iPhone 14 Pro Max', $familyNames);
        $this->assertNotNull($engine->interpret('iPhone 14 Pro Max'));
        $this->assertNotNull($engine->interpret('gold'));
        $this->assertNotNull($engine->interpret('256'));

        $intent = $engine->interpret('iPhone 14 Pro Max ۲۵۶ gold');
        $this->assertNotNull($intent);
        $this->assertContains((int) $storage->id, array_keys($intent->attributeFilters));
        $this->assertContains((int) $color->id, array_keys($intent->attributeFilters));
        $this->assertSame('256', (string) $intent->attributeFilters[$storage->id]);
        $this->assertSame('طلایی', $intent->attributeFilters[$color->id]);
    }

    public function test_search_intent_filters_public_listings_by_model_and_attributes(): void
    {
        $brand = Brand::query()->where('name_en', 'Apple')->firstOrFail();
        $model = PhoneModel::query()->where('name_en', 'iPhone 14 Pro Max')->firstOrFail();
        $color = Attribute::query()->where('slug', 'color')->firstOrFail();
        $storage = Attribute::query()->where('slug', 'storage')->firstOrFail();
        $matching = $this->listing($brand, $model, 'gold-match');
        $wrongColor = $this->listing($brand, $model, 'wrong-color');
        $wrongModel = PhoneModel::query()->where('name_en', 'iPhone 14 Pro')->firstOrFail();
        $wrongModelListing = $this->listing($brand, $wrongModel, 'wrong-model');

        foreach ([[$matching, 'طلایی'], [$wrongColor, 'مشکی'], [$wrongModelListing, 'طلایی']] as [$listing, $colorValue]) {
            ListingAttributeValue::query()->create([
                'listing_id' => $listing->id, 'attribute_id' => $color->id, 'value_string' => $colorValue,
            ]);
            ListingAttributeValue::query()->create([
                'listing_id' => $listing->id, 'attribute_id' => $storage->id, 'value_integer' => 256,
            ]);
        }

        SearchSynonym::query()->create([
            'term' => 'طلایی', 'synonym' => 'gold', 'language' => 'en',
            'target_type' => 'attribute_value', 'attribute_id' => $color->id,
            'attribute_value' => 'طلایی', 'is_active' => true, 'priority' => 10,
        ]);
        $intent = app(SearchEngine::class)->interpret('iPhone 14 Pro Max 256 gold');
        $this->assertNotNull($intent);

        $results = app(SearchIntentApplier::class)
            ->apply(Listing::query()->published(), $intent)
            ->pluck('id')->all();

        $this->assertSame([$matching->id], $results);

        $response = $this->get(route('listings.index', ['q' => 'iPhone 14 Pro Max 256 gold']));
        $response->assertOk();
        $this->assertSame(
            [$matching->id],
            $response->viewData('listings')->getCollection()->pluck('id')->all(),
        );
    }

    public function test_storefront_search_uses_the_same_catalog_search_engine(): void
    {
        $seller = User::factory()->create();
        $store = SellerStore::query()->create([
            'user_id' => $seller->id, 'slug' => 'catalog-search-store', 'name' => 'فروشگاه جستجو',
            'is_enabled' => true, 'approval_status' => 'approved',
        ]);
        $brand = Brand::query()->where('name_en', 'Apple')->firstOrFail();
        $model = PhoneModel::query()->where('name_en', 'iPhone 14 Pro Max')->firstOrFail();
        $color = Attribute::query()->where('slug', 'color')->firstOrFail();
        $storage = Attribute::query()->where('slug', 'storage')->firstOrFail();
        $listing = $this->listing($brand, $model, 'store-match', $seller);
        ListingAttributeValue::query()->create([
            'listing_id' => $listing->id, 'attribute_id' => $color->id, 'value_string' => 'طلایی',
        ]);
        ListingAttributeValue::query()->create([
            'listing_id' => $listing->id, 'attribute_id' => $storage->id, 'value_integer' => 256,
        ]);
        SearchSynonym::query()->create([
            'term' => 'طلایی', 'synonym' => 'gold', 'language' => 'en',
            'target_type' => 'attribute_value', 'attribute_id' => $color->id,
            'attribute_value' => 'طلایی', 'is_active' => true, 'priority' => 10,
        ]);

        $this->get(route('storefront.show', $store, false).'?q='.urlencode('iPhone 14 Pro Max 256 gold'))
            ->assertOk()
            ->assertSee($listing->title);
    }

    public function test_search_suggestions_only_offer_facets_available_for_the_current_unordered_query(): void
    {
        $brand = Brand::query()->where('name_en', 'Apple')->firstOrFail();
        $model = PhoneModel::query()->where('name_en', 'iPhone 14 Pro Max')->firstOrFail();
        $storage = Attribute::query()->where('slug', 'storage')->firstOrFail();
        $color = Attribute::query()->where('slug', 'color')->firstOrFail();
        $partNumber = Attribute::query()->create([
            'name' => 'پارت نامبر', 'slug' => 'part_number', 'type' => 'select',
            'options' => ['CH', 'ZA'], 'is_filterable' => true, 'is_active' => true,
            'sort_order' => 100,
        ]);
        $model->attributes()->attach($partNumber->id, ['is_required' => false, 'sort_order' => 100]);

        $available = [
            ['slug' => 'za-blue', 'part' => 'ZA', 'color' => 'آبی', 'storage' => 256],
            ['slug' => 'za-black', 'part' => 'ZA', 'color' => 'مشکی', 'storage' => 256],
            ['slug' => 'ch-gold', 'part' => 'CH', 'color' => 'طلایی', 'storage' => 256],
            ['slug' => 'ch-128', 'part' => 'CH', 'color' => 'طلایی', 'storage' => 128],
        ];

        foreach ($available as $row) {
            $listing = $this->listing($brand, $model, $row['slug']);
            ListingAttributeValue::query()->create([
                'listing_id' => $listing->id, 'attribute_id' => $storage->id, 'value_integer' => $row['storage'],
            ]);
            ListingAttributeValue::query()->create([
                'listing_id' => $listing->id, 'attribute_id' => $partNumber->id, 'value_string' => $row['part'],
            ]);
            ListingAttributeValue::query()->create([
                'listing_id' => $listing->id, 'attribute_id' => $color->id, 'value_string' => $row['color'],
            ]);
        }

        $initialFacets = collect($this->getJson(route('listings.search.suggestions', ['q' => 'iPhone 14 Pro Max 256']))
            ->assertOk()
            ->assertJsonPath('facetContext.count', 1)
            ->assertJsonPath('facetContext.models.0', 'iPhone 14 Pro Max')
            ->json('facets'))->keyBy('slug');

        $this->assertSame(['CH', 'ZA'], $initialFacets->get('part_number')['values']);
        $this->assertEqualsCanonicalizing(['آبی', 'مشکی', 'طلایی'], $initialFacets->get('color')['values']);

        $filteredFacets = collect($this->getJson(route('listings.search.suggestions', ['q' => '256 ZA iPhone 14 Pro Max']))
            ->assertOk()->json('facets'))->keyBy('slug');

        $this->assertArrayNotHasKey('part_number', $filteredFacets->all());
        $this->assertSame(['آبی', 'مشکی'], $filteredFacets->get('color')['values']);
        $this->assertArrayNotHasKey('registration_status', $filteredFacets->all());
    }

    public function test_search_suggestions_include_a_model_recognized_by_the_catalog_parser(): void
    {
        $brand = Brand::query()->where('name_en', 'Apple')->firstOrFail();
        $model = PhoneModel::query()->where('name_en', 'iPhone 14 Pro Max')->firstOrFail();
        $this->listing($brand, $model, 'parsed-model-suggestion');
        SearchSynonym::query()->create([
            'term' => 'مدل ویژه', 'synonym' => 'iPhone 14 Pro Max', 'language' => 'fa',
            'target_type' => 'model', 'phone_model_id' => $model->id,
            'is_active' => true, 'priority' => 10,
        ]);

        $response = $this->getJson(route('listings.search.suggestions', ['q' => 'مدل ویژه']))->assertOk();

        $this->assertContains($model->id, collect($response->json('models'))->pluck('id')->all());
        $this->assertSame('model', collect($response->json('models'))->firstWhere('id', $model->id)['type']);
    }

    public function test_feature_only_search_suggests_top_models_and_total_public_listing_count(): void
    {
        $brand = Brand::query()->where('name_en', 'Apple')->firstOrFail();
        $color = Attribute::query()->where('slug', 'color')->firstOrFail();
        $color->update(['options' => array_values(array_unique([...($color->options ?? []), 'Silver']))]);
        $models = PhoneModel::query()->where('brand_id', $brand->id)->where('is_active', true)->orderBy('id')->take(6)->get();
        $this->assertCount(6, $models);

        $counts = [3, 2, 2, 1, 1, 1];
        foreach ($models as $index => $model) {
            for ($listingIndex = 0; $listingIndex < $counts[$index]; $listingIndex++) {
                $listing = $this->listing($brand, $model, 'silver-'.$index.'-'.$listingIndex);
                ListingAttributeValue::query()->create([
                    'listing_id' => $listing->id, 'attribute_id' => $color->id, 'value_string' => 'Silver',
                ]);
            }
        }

        $wrongColor = $this->listing($brand, $models->first(), 'silver-search-wrong-color');
        ListingAttributeValue::query()->create([
            'listing_id' => $wrongColor->id, 'attribute_id' => $color->id, 'value_string' => 'Black',
        ]);

        $hiddenListing = $this->listing($brand, $models->first(), 'silver-search-hidden');
        $hiddenListing->update(['is_user_disabled' => true]);
        ListingAttributeValue::query()->create([
            'listing_id' => $hiddenListing->id, 'attribute_id' => $color->id, 'value_string' => 'Silver',
        ]);

        $response = $this->getJson(route('listings.search.suggestions', ['q' => 'silver']))->assertOk();
        $response->assertJsonPath('featureSearch.summary', 'رنگ Silver')
            ->assertJsonPath('featureSearch.count', 10);

        $suggestedModels = $response->json('featureSearch.models');
        $this->assertCount(5, $suggestedModels);
        $this->assertSame($models->first()->id, $suggestedModels[0]['id']);
        $this->assertSame(3, $suggestedModels[0]['count']);
        $this->assertSame(2, $suggestedModels[1]['count']);
    }

    public function test_unrecognized_query_does_not_offer_generic_attribute_facets(): void
    {
        $response = $this->getJson(route('listings.search.suggestions', ['q' => 'unrecognized phrase']))
            ->assertOk()
            ->assertJsonPath('facetContext', null)
            ->assertJsonPath('facets', []);

        $this->assertNull($response->json('featureSearch'));
    }

    private function listing(Brand $brand, PhoneModel $model, string $slug, ?User $seller = null): Listing
    {
        return Listing::query()->create([
            'user_id' => ($seller ?? User::factory()->create())->id,
            'brand_id' => $brand->id,
            'phone_model_id' => $model->id,
            'title' => 'تست '.$slug,
            'slug' => Str::uuid()->toString(),
            'price' => 10000000,
            'status' => ListingStatus::Approved,
            'published_at' => now(),
        ]);
    }
}
