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

class PhaseTwoHundredFiftySevenAdminUserRegistrationDateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_admin_user_list_displays_registration_date_in_persian_digits(): void
    {
        $admin = User::factory()->create([
            'name' => 'مدیر تست',
            'role' => 'admin',
        ]);
        $user = User::factory()->create([
            'name' => 'کاربر تاریخ ثبت‌نام',
            'created_at' => '2024-03-20 10:30:00',
            'updated_at' => '2024-03-20 10:30:00',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('تاریخ ثبت‌نام')
            ->assertSee('۱۴۰۳/۰۱/۰۱')
            ->assertSee('کاربر تاریخ ثبت‌نام');
    }

    public function test_admin_user_name_registration_date_and_listing_columns_are_sortable(): void
    {
        $admin = User::factory()->create(['name' => 'Zulu admin', 'role' => 'admin']);
        $alpha = User::factory()->create(['name' => 'Alpha user', 'created_at' => '2024-01-01 10:00:00']);
        $beta = User::factory()->create(['name' => 'Beta user', 'created_at' => '2024-02-01 10:00:00']);
        $brand = Brand::query()->firstOrFail();

        foreach (range(1, 2) as $index) {
            Listing::query()->create([
                'user_id' => $beta->id,
                'brand_id' => $brand->id,
                'phone_model_id' => $brand->phoneModels()->firstOrFail()->id,
                'title' => 'آگهی مرتب‌سازی '.$index,
                'slug' => Str::uuid()->toString(),
                'price' => 1000000,
                'status' => ListingStatus::Pending,
            ]);
        }

        $this->actingAs($admin)->get(route('admin.users.index', ['sort' => 'name', 'direction' => 'asc']))
            ->assertOk()
            ->assertViewHas('users', fn ($users): bool => $users->getCollection()->take(2)->pluck('id')->all() === [$alpha->id, $beta->id])
            ->assertSee(route('admin.users.index', ['sort' => 'name', 'direction' => 'desc']))
            ->assertSee(route('admin.users.index', ['sort' => 'created_at', 'direction' => 'asc']))
            ->assertSee(route('admin.users.index', ['sort' => 'listings', 'direction' => 'asc']));

        $this->actingAs($admin)->get(route('admin.users.index', ['sort' => 'listings', 'direction' => 'desc']))
            ->assertOk()
            ->assertViewHas('users', fn ($users): bool => $users->first()?->is($beta));
    }
}
