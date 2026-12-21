<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\PhoneModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminPhoneModelDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_delete_an_unused_model(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create()->forceFill(['role' => 'admin']);
        $admin->save();
        $brand = Brand::create(['name' => 'Test', 'slug' => 'test']);
        $model = PhoneModel::create(['brand_id' => $brand->id, 'name' => 'Unused', 'slug' => 'unused', 'is_active' => true]);
        Storage::disk('public')->put('device-gallery/'.$model->id.'/image.webp', 'test');

        $this->actingAs($admin)->delete(route('admin.phone-models.destroy', $model))->assertRedirect()->assertSessionHas('status');
        $this->assertDatabaseMissing('phone_models', ['id' => $model->id]);
        Storage::disk('public')->assertMissing('device-gallery/'.$model->id.'/image.webp');
    }

    public function test_model_with_a_listing_cannot_be_deleted(): void
    {
        $admin = User::factory()->create()->forceFill(['role' => 'admin']);
        $admin->save();
        $brand = Brand::create(['name' => 'Test', 'slug' => 'test']);
        $model = PhoneModel::create(['brand_id' => $brand->id, 'name' => 'Used', 'slug' => 'used', 'is_active' => true]);
        Listing::create(['user_id' => $admin->id, 'brand_id' => $brand->id, 'phone_model_id' => $model->id, 'title' => 'Test', 'slug' => (string) Str::uuid(), 'price' => 1000, 'status' => ListingStatus::Sold]);

        $this->actingAs($admin)->delete(route('admin.phone-models.destroy', $model))->assertRedirect()->assertSessionHasErrors('model');
        $this->assertDatabaseHas('phone_models', ['id' => $model->id]);
    }
}
