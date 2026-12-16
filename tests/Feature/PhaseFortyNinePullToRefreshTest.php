<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhaseFortyNinePullToRefreshTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_exposes_mobile_pull_to_refresh_feedback(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('pullToRefresh', false)
            ->assertSee('@touchcancel="resetGesture()"', false)
            ->assertSee('برای تازه‌سازی بیشتر بکشید')
            ->assertSee('برای تازه‌سازی رها کنید')
            ->assertSee('در حال تازه‌سازی...', false);
    }
}
