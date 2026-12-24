<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Listing;
use App\Models\PhoneModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ListingBulkActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_bulk_actions_respect_status_and_selected_ids(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create();
        $brand = Brand::create(['name' => 'Brand', 'slug' => 'bulk-actions-brand']);
        $model = PhoneModel::create(['brand_id' => $brand->id, 'name' => 'Model', 'slug' => 'bulk-actions-model']);
        $listings = collect(range(1, 3))->map(fn ($number) => Listing::create([
            'user_id' => $owner->id, 'brand_id' => $brand->id, 'phone_model_id' => $model->id,
            'title' => 'Listing '.$number, 'slug' => 'bulk-action-'.$number, 'price' => 100, 'status' => 'pending',
        ]));
        $this->actingAs($admin)->get(route('admin.listings.index'))->assertOk()
            ->assertSee('عملیات گروهی')->assertSee('منقضی شده');
        $url = route('admin.listings.bulk-action');
        $ids = [$listings[0]->id, $listings[1]->id];
        $this->post($url, ['ids' => $ids, 'action' => 'approve'])->assertSessionHas('status');
        $this->assertSame('approved', $listings[0]->fresh()->status->value);
        $this->assertSame('pending', $listings[2]->fresh()->status->value);
        $this->post($url, ['ids' => $ids, 'action' => 'expired'])->assertSessionHas('status');
        $this->assertSame('expired', $listings[0]->fresh()->status->value);
        $this->assertNotNull($listings[0]->fresh()->expires_at);
        $this->post($url, ['ids' => [$listings[2]->id], 'action' => 'reject'])->assertSessionHasErrors('rejection_reason');
        $this->post($url, ['ids' => [$listings[2]->id], 'action' => 'reject', 'rejection_reason' => 'اطلاعات ناقص است'])
            ->assertSessionHas('status');
        $this->assertSame('rejected', $listings[2]->fresh()->status->value);
        $this->post($url, ['ids' => [$listings[2]->id], 'action' => 'approve'])->assertSessionHas('status');
        $this->post($url, ['ids' => [$listings[2]->id], 'action' => 'sold'])->assertSessionHas('status');
        $this->assertSame('sold', $listings[2]->fresh()->status->value);
        $this->post($url, ['ids' => [$listings[0]->id], 'action' => 'archive'])->assertSessionHas('status');
        $this->assertSoftDeleted('listings', ['id' => $listings[0]->id]);
    }
}
