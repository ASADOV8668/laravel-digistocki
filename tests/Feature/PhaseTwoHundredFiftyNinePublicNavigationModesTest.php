<?php

namespace Tests\Feature;

use App\Models\SellerStore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PhaseTwoHundredFiftyNinePublicNavigationModesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_navigation_contains_favorites_stores_and_chat_without_profile(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('<span>خانه</span>', false)
            ->assertDontSee('<span>آگهی‌ها</span>', false)
            ->assertSee('آگهی‌ها')
            ->assertSee('موردعلاقه')
            ->assertSee('فروشگاه‌ها')
            ->assertSee('چت')
            ->assertDontSee('href="' . route('listings.create') . '"', false);

        $this->assertStringNotContainsString('پروفایل', $this->bottomNavigation($response));
        $response->assertSee('ورود به حساب');
    }

    public function test_listing_action_is_available_and_profile_remains_in_hamburger_menu_for_a_user_who_can_post(): void
    {
        $user = User::factory()->create(['can_post_listings' => true]);
        SellerStore::create([
            'user_id' => $user->id,
            'slug' => 'navigation-seller-store',
            'name' => 'فروشگاه ناوبری',
            'approval_status' => 'approved',
            'is_enabled' => true,
        ]);

        $response = $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('ثبت آگهی')
            ->assertSee('href="' . route('listings.create') . '"', false)
            ->assertDontSee('aria-label="پروفایل"', false)
            ->assertSee('href="' . route('profile.edit') . '"', false)
            ->assertSee('چت');

        $this->assertStringContainsString('ثبت آگهی', $this->bottomNavigation($response));
        $this->assertStringNotContainsString('پروفایل', $this->bottomNavigation($response));
    }

    public function test_user_without_a_store_keeps_the_general_navigation_mode(): void
    {
        $user = User::factory()->create(['can_post_listings' => true]);

        $response = $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('href="' . route('listings.create') . '"', false)
            ->assertSee('aria-label="اعلان‌ها"', false)
            ->assertSee('پروفایل');

        $this->assertStringNotContainsString('پروفایل', $this->bottomNavigation($response));
        $response->assertSee('href="'.route('profile.edit').'"', false);
    }

    private function bottomNavigation(TestResponse $response): string
    {
        $this->assertSame(1, preg_match('/<nav id="public-bottom-navigation".*?<\/nav>/s', $response->getContent(), $matches));

        return $matches[0];
    }
}
