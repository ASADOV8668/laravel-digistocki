<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\PhoneModel;
use App\Models\SearchAnalyticsEvent;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SearchAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_and_no_result_events_are_recorded_without_personal_search_data(): void
    {
        $this->seed(CatalogSeeder::class);

        $this->get(route('listings.index', ['q' => 'samsong']))->assertOk();

        $search = SearchAnalyticsEvent::query()->where('event_name', 'search_performed')->firstOrFail();
        $this->assertSame('samsong', $search->query);
        $this->assertDatabaseHas('search_analytics_events', ['search_id' => $search->search_id, 'event_name' => 'search_no_results']);
        $this->assertSame(64, strlen((string) $search->visitor_hash));

        $this->get(route('listings.index', ['q' => '09123456789']))->assertOk();
        $this->assertDatabaseMissing('search_analytics_events', ['query' => '09123456789']);
    }

    public function test_listing_views_and_contact_actions_are_linked_to_the_originating_search(): void
    {
        $this->seed(CatalogSeeder::class);
        $this->get(route('listings.index', ['q' => 'Galaxy']))->assertOk();
        $search = SearchAnalyticsEvent::query()->where('event_name', 'search_performed')->firstOrFail();
        $user = User::factory()->create();
        $brand = Brand::query()->firstOrFail();
        $model = PhoneModel::query()->where('brand_id', $brand->id)->firstOrFail();
        $listing = Listing::query()->create([
            'user_id' => $user->id, 'brand_id' => $brand->id, 'phone_model_id' => $model->id,
            'title' => 'Analytics test '.Str::random(6), 'slug' => Str::uuid()->toString(),
            'price' => 1000000, 'status' => ListingStatus::Approved, 'published_at' => now(),
        ]);

        $this->postJson(route('search.analytics.events.store'), [
            'event' => 'search_result_clicked', 'search_id' => $search->search_id, 'listing_id' => $listing->id,
        ])->assertCreated()->assertJson(['recorded' => true]);
        $this->get(route('listings.show', ['listing' => $listing, 'search_id' => $search->search_id]))->assertOk();
        $this->postJson(route('search.analytics.events.store'), [
            'event' => 'seller_contact_clicked', 'search_id' => $search->search_id, 'listing_id' => $listing->id,
        ])->assertCreated()->assertJson(['recorded' => true]);

        $this->assertDatabaseHas('search_analytics_events', ['search_id' => $search->search_id, 'event_name' => 'listing_viewed', 'listing_id' => $listing->id]);
        $this->assertDatabaseHas('search_analytics_events', ['search_id' => $search->search_id, 'event_name' => 'search_result_clicked', 'listing_id' => $listing->id]);
        $this->assertDatabaseHas('search_analytics_events', ['search_id' => $search->search_id, 'event_name' => 'seller_contact_clicked', 'listing_id' => $listing->id]);
    }

    public function test_admin_search_analytics_dashboard_uses_recorded_events(): void
    {
        $this->seed(CatalogSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->get(route('listings.index', ['q' => 'iPhone']))->assertOk();

        $this->actingAs($admin)->get(route('admin.search-analytics.index'))
            ->assertOk()->assertSee('تحلیل و مانیتورینگ رفتار جستجو')->assertSee('قیف جستجو تا ارتباط');
    }
}
