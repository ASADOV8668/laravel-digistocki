<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCatalogNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_vocabulary_is_in_the_active_catalog_navigation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $catalog = (new \DOMXPath($document))->query('//*[@id="admin-nav-catalog"]')->item(0);

        $this->assertNotNull($catalog);
        foreach (['ویژگی‌های محصول', 'فرهنگ واژگان', 'فهرست واژگان', 'دسته‌بندی واژگان', 'ترجمه‌ها و مترادف‌ها', 'پیشنهادهای خودکار'] as $label) {
            $this->assertStringContainsString($label, $catalog->textContent);
        }
    }
}
