<?php

namespace Tests\Feature;

use App\Models\SellerStore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HamburgerMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_hamburger_menu_contains_expected_links(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('گزارش‌های من')
            ->assertSee('پروفایل')
            ->assertSee('راهنما و پشتیبانی')
            ->assertSee('درخواست پنل فروشگاهی')
            ->assertDontSee('> خانه</a>', false)
            ->assertDontSee('چت‌ها')
            ->assertDontSee('علاقه‌مندی‌ها')
            ->assertDontSee('آگهی‌ها</a>', false);
    }

    public function test_approved_store_owner_does_not_see_store_links_in_hamburger_menu(): void
    {
        $user = User::factory()->create();
        SellerStore::create([
            'user_id' => $user->id,
            'slug' => 'hamburger-menu-store',
            'name' => 'فروشگاه منوی همبرگری',
            'approval_status' => 'approved',
            'is_enabled' => true,
        ]);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('آگهی‌های من')
            ->assertDontSee('فروشگاه من')
            ->assertDontSee('درخواست پنل فروشگاهی')
            ->assertDontSee('چت‌ها')
            ->assertDontSee('علاقه‌مندی‌ها');
    }
}
