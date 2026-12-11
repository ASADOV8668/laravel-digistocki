<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\SearchDictionaryCandidate;
use App\Models\User;
use App\Services\SearchDictionaryLearner;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SearchDictionaryLearnerTest extends TestCase
{
    use RefreshDatabase;

    public function test_low_result_typo_is_recorded_as_a_catalog_candidate(): void
    {
        $this->seed(CatalogSeeder::class);

        app(SearchDictionaryLearner::class)->observe('samsong', 0);

        $this->assertDatabaseHas('search_dictionary_candidates', [
            'term' => 'samsong',
            'replacement' => 'Samsung',
            'target_type' => 'brand',
            'status' => 'pending',
            'search_count' => 1,
        ]);
    }

    public function test_three_character_persian_model_typo_is_recorded_as_a_candidate(): void
    {
        $this->seed(CatalogSeeder::class);
        Cache::forget('search_dictionary.catalog_lexicon.v1');

        app(SearchDictionaryLearner::class)->observe('13 مگس', 0);

        $model = \App\Models\PhoneModel::query()->where('name_en', 'iPhone 13 Pro Max')->firstOrFail();
        $this->assertDatabaseHas('search_dictionary_candidates', [
            'term' => 'مگس',
            'replacement' => 'مکس',
            'target_type' => 'model',
            'target_id' => $model->id,
            'phone_model_id' => $model->id,
            'status' => 'pending',
        ]);
    }

    public function test_submitted_listing_search_records_a_review_candidate(): void
    {
        $this->seed(CatalogSeeder::class);

        $this->get(route('listings.index', ['q' => 'samsong']))->assertOk();

        $this->assertDatabaseHas('search_dictionary_candidates', [
            'term' => 'samsong', 'replacement' => 'Samsung', 'status' => 'pending',
        ]);
    }

    public function test_common_or_sensitive_searches_are_not_recorded(): void
    {
        $this->seed(CatalogSeeder::class);
        $learner = app(SearchDictionaryLearner::class);

        $learner->observe('samsung', 0);
        $learner->observe('contact me at person@example.com 09123456789', 0);
        $learner->observe('samsong', 3);

        $this->assertDatabaseCount('search_dictionary_candidates', 0);
    }

    public function test_admin_can_approve_candidate_into_active_search_alias(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $samsung = Brand::query()->where('name_en', 'Samsung')->firstOrFail();
        $candidate = $this->candidate($samsung);

        $this->actingAs($admin)
            ->patch(route('admin.search.dictionary-candidates.approve', $candidate), [
                'term' => 'samsong', 'replacement' => 'Samsung', 'priority' => 75,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('search_aliases', [
            'term' => 'samsong', 'replacement' => 'Samsung', 'target_type' => 'brand',
            'target_id' => $samsung->id, 'brand_id' => $samsung->id,
            'is_active' => true, 'priority' => 75,
        ]);
        $this->assertDatabaseHas('search_dictionary_candidates', [
            'id' => $candidate->id, 'status' => 'approved', 'approved_by' => $admin->id,
        ]);
    }

    public function test_admin_can_reject_candidate_without_creating_an_alias(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $candidate = $this->candidate(Brand::query()->where('name_en', 'Samsung')->firstOrFail());

        $this->actingAs($admin)
            ->patch(route('admin.search.dictionary-candidates.reject', $candidate))
            ->assertRedirect();

        $this->assertDatabaseHas('search_dictionary_candidates', ['id' => $candidate->id, 'status' => 'rejected']);
        $this->assertDatabaseCount('search_aliases', 0);
    }

    private function candidate(Brand $brand): SearchDictionaryCandidate
    {
        $term = 'samsong';
        $replacement = 'Samsung';
        $targetHash = hash('sha256', implode('|', ['brand', $brand->id, '', '']));

        return SearchDictionaryCandidate::query()->create([
            'term' => $term,
            'replacement' => $replacement,
            'language' => 'en',
            'target_type' => 'brand',
            'target_id' => $brand->id,
            'brand_id' => $brand->id,
            'term_hash' => hash('sha256', $term),
            'replacement_hash' => hash('sha256', $replacement),
            'target_hash' => $targetHash,
            'confidence' => 85,
            'search_count' => 1,
            'result_count' => 0,
            'status' => 'pending',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);
    }
}
