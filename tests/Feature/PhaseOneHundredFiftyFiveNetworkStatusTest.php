<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhaseOneHundredFiftyFiveNetworkStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_layout_contains_an_accessible_offline_status_banner(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('networkStatus(', false)
            ->assertSee('اتصال به سایت برقرار نیست')
            ->assertSee('aria-live="polite"', false);
    }

    public function test_network_status_listens_to_browser_connectivity_events(): void
    {
        $script = file_get_contents(resource_path('js/app.js'));

        $this->assertNotFalse($script);
        $this->assertStringContainsString('window.networkStatus', $script);
        $this->assertStringContainsString('fetch(this.probeUrl', $script);
        $this->assertStringContainsString("response.status === 204", $script);
        $this->assertStringContainsString("window.addEventListener('online'", $script);
        $this->assertStringContainsString("window.addEventListener('offline'", $script);
    }

    public function test_connectivity_probe_returns_a_fresh_site_response(): void
    {
        $response = $this->get(route('connectivity.check'));

        $response->assertNoContent()->assertHeader('X-DigiStocki-Connectivity', 'ok');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control', ''));
    }

    public function test_admin_layout_does_not_render_public_network_banner(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/admin.blade.php'));

        $this->assertNotFalse($layout);
        $this->assertStringNotContainsString('networkStatus()', $layout);
    }
}
