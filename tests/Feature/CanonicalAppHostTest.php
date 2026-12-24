<?php

namespace Tests\Feature;

use Tests\TestCase;

class CanonicalAppHostTest extends TestCase
{
    public function test_production_requests_from_www_are_redirected_to_the_configured_app_host(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://digistocki.com']);

        $this->get('https://www.digistocki.com/login?next=admin')
            ->assertRedirect('https://digistocki.com/login?next=admin');
    }

    public function test_production_requests_on_the_configured_app_host_are_not_redirected(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://digistocki.com']);

        $this->get('https://digistocki.com/login')->assertOk();
    }
}
