<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhaseOneHundredNinetyTwoListingAccessibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_listing_filters_and_ajax_results_expose_semantic_accessibility_hooks(): void
    {
        $view = file_get_contents(resource_path('views/listings/index.blade.php'));
        $card = file_get_contents(resource_path('views/components/listing-card.blade.php'));

        $this->assertNotFalse($view);
        $this->assertNotFalse($card);
        $this->assertStringContainsString('role="region"', $view);
        $this->assertStringContainsString('aria-labelledby="listing-filters-title"', $view);
        $this->assertStringContainsString('@keydown.escape.window="filtersOpen = false"', $view);
        $this->assertStringContainsString('role="search"', $view);
        $this->assertStringContainsString('aria-live="polite"', $view);
        $this->assertStringContainsString('aria-atomic="false"', $view);
        $this->assertStringContainsString('decoding="async"', $card);
    }

    public function test_listing_cards_include_accessible_image_gallery_controls(): void
    {
        $card = file_get_contents(resource_path('views/components/listing-card.blade.php'));
        $script = file_get_contents(resource_path('js/app.js'));
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $builtScript = file_get_contents(public_path('build/'.$manifest['resources/js/app.js']['file']));

        $this->assertStringContainsString('data-listing-card-gallery', $card);
        $this->assertStringContainsString('data-listing-gallery-prev', $card);
        $this->assertStringContainsString('data-listing-gallery-next', $card);
        $this->assertStringContainsString('تصویر قبلی آگهی', $card);
        $this->assertStringContainsString('تصویر بعدی آگهی', $card);
        $this->assertStringContainsString('currentMedia.type === \'video\'', $card);
        $this->assertStringContainsString('items.length > 1', $card);
        $this->assertStringContainsString('window.listingCardGallery =', $script);
        $this->assertStringContainsString('this.index = (this.index + direction + this.items.length) % this.items.length;', $script);
        $this->assertStringContainsString('listingCardGallery', $builtScript);
    }
}
