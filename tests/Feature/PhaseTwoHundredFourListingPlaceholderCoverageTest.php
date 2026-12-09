<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PhaseTwoHundredFourListingPlaceholderCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_autocomplete_returns_the_shared_placeholder_for_image_less_listings(): void
    {
        $this->seed(CatalogSeeder::class);
        $brand = Brand::where('name_en', 'Apple')->firstOrFail();
        $model = $brand->phoneModels()->firstOrFail();

        Listing::create([
            'user_id' => User::factory()->create()->id,
            'brand_id' => $brand->id,
            'phone_model_id' => $model->id,
            'title' => 'آگهی بدون تصویر برای autocomplete',
            'slug' => Str::uuid(),
            'price' => 25000000,
            'status' => ListingStatus::Approved,
            'published_at' => now(),
            'expires_at' => now()->addDays(30),
        ]);

        $this->getJson(route('listings.autocomplete', ['q' => 'autocomplete']))
            ->assertOk()
            ->assertJsonPath('0.image', asset('images/listing-placeholder.svg'));
    }

    public function test_listing_card_keeps_the_shared_placeholder_asset(): void
    {
        foreach ([
            resource_path('views/components/listing-card.blade.php'),
            resource_path('views/admin/listings/index.blade.php'),
            resource_path('views/dashboard.blade.php'),
        ] as $path) {
            $this->assertStringContainsString('listing-placeholder.svg', file_get_contents($path));
        }
    }

    public function test_listing_card_uses_the_model_default_image_before_the_placeholder(): void
    {
        $view = file_get_contents(resource_path('views/components/listing-card.blade.php'));

        $this->assertStringContainsString('DefaultListingImage::class', $view);
        $this->assertStringContainsString('$imageUrl', $view);
        $this->assertStringContainsString('$defaultImage ?? asset', $view);
    }

    public function test_default_model_image_is_displayed_as_a_filled_detail_gallery(): void
    {
        $view = file_get_contents(resource_path('views/listings/show.blade.php'));

        $this->assertStringContainsString('aspect-[4/3] overflow-hidden', $view);
        $this->assertStringContainsString('class="block h-full w-full rounded-lg object-cover"', $view);
    }
}
