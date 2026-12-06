<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Models\Brand;
use App\Models\Listing;
use App\Models\ListingRejectionReason;
use App\Models\Support\Article;
use App\Models\Support\Category;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ListingRejectionGuideSeeder;
use Database\Seeders\SupportCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ListingRejectionReasonsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_records_multiple_reasons_and_seller_sees_the_original_titles(): void
    {
        $this->seed(CatalogSeeder::class);
        $this->assertDatabaseCount('listing_rejection_reasons', 12);
        $brand = Brand::firstOrFail();
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $listing = Listing::create([
            'user_id' => $owner->id, 'brand_id' => $brand->id,
            'phone_model_id' => $brand->phoneModels()->firstOrFail()->id,
            'title' => 'آگهی آزمون دلایل رد', 'slug' => Str::uuid(), 'price' => 1000000, 'status' => ListingStatus::Pending,
        ]);
        $options = ListingRejectionReason::orderBy('position')->limit(2)->get();
        $first = $options->first();
        $note = 'توضیح اختصاصی مدیر برای این آگهی';
        $url = route('admin.listings.reject', $listing);
        $payload = ['expected_status' => 'pending', 'reason_ids' => $options->modelKeys(), 'rejection_reason' => $note];
        $this->actingAs($owner)->patchJson($url, $payload)->assertForbidden();
        $this->actingAs($admin)->get(route('admin.listings.index'))->assertOk()
            ->assertSee('aria-haspopup="dialog"', false)
            ->assertSee('<dialog id="reject-listing-'.$listing->id.'"', false)
            ->assertSee('توضیحات مدیر')->assertSee($first->title)
            ->assertSee('ثبت و رد آگهی')->assertSee('انصراف');
        $this->patchJson($url, ['expected_status' => 'approved', 'reason_ids' => $options->modelKeys()])->assertUnprocessable();
        $this->patchJson($url, ['reason_ids' => [$first->id, $first->id]])->assertJsonValidationErrors('reason_ids.0');
        $this->patchJson($url, $payload)->assertOk()->assertJsonPath('status', 'rejected');
        $this->assertDatabaseHas('listing_rejections', ['listing_id' => $listing->id, 'admin_id' => $admin->id, 'note' => $note]);
        $this->assertDatabaseCount('listing_rejection_selections', 2);
        $this->patchJson($url, $payload)->assertUnprocessable();
        $this->assertDatabaseCount('listing_rejections', 1);
        $this->assertSame(1, $owner->notifications()->count());
        $this->patchJson(route('admin.listings.approve', $listing), ['expected_status' => 'pending'])->assertUnprocessable();

        $reasonsRoute = 'admin.listings.rejection-reasons.';
        $this->patch(route($reasonsRoute.'update', $first), ['title' => 'عنوان تازه', 'position' => 5, 'active' => 0])->assertSessionHasNoErrors();
        $this->delete(route($reasonsRoute.'destroy', $first))->assertSessionHasErrors('reason');
        $this->post(route($reasonsRoute.'store'), ['title' => 'دلیل قابل حذف', 'position' => 50, 'active' => 1])->assertSessionHasNoErrors();
        $unused = ListingRejectionReason::where('title', 'دلیل قابل حذف')->firstOrFail();
        $this->delete(route($reasonsRoute.'destroy', $unused))->assertSessionHasNoErrors();
        $this->assertModelMissing($unused);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee($first->title)->assertSee($options->last()->title)->assertSee($note)->assertDontSee('عنوان تازه');
        $this->get(route('listings.edit', $listing))->assertOk()->assertSee($first->title)->assertSee($note);

        $this->actingAs($admin)->patchJson(route('admin.listings.approve', $listing), ['expected_status' => 'rejected'])->assertOk();
        $this->patchJson($url, ['reason_ids' => [$first->id]])->assertJsonValidationErrors('reason_ids');
        $this->patchJson($url, ['reason_ids' => [$options->last()->id]])->assertOk();
        $this->assertNull($listing->fresh()->rejection_reason);
        $this->assertDatabaseCount('listing_rejections', 2);
        $this->assertSame([$options->last()->id], $listing->fresh()->latestRejection->reasons->modelKeys());

        $this->patchJson(route('admin.listings.approve', $listing), ['expected_status' => 'rejected'])->assertOk();
        $this->patchJson($url, ['rejection_reason' => $note])->assertOk();
        $decision = $listing->fresh()->latestRejection;
        $this->assertSame($note, $decision->note);
        $this->assertSame($admin->name, $decision->admin_name);
        $this->assertNotNull($decision->created_at);
        $this->assertCount(0, $decision->reasons);

        $this->patchJson(route('admin.listings.approve', $listing), ['expected_status' => 'rejected'])->assertOk();
        $secondActive = ListingRejectionReason::whereNotIn('id', $options->modelKeys())->where('active', true)->firstOrFail();
        $this->patchJson($url, ['reason_ids' => [$options->last()->id, $secondActive->id]])->assertOk();
        $decision = $listing->fresh()->latestRejection;
        $this->assertNull($decision->note);
        $this->assertEqualsCanonicalizing([$options->last()->id, $secondActive->id], $decision->reasons->modelKeys());
        $this->assertDatabaseCount('listing_rejections', 4);
    }

    public function test_guide_reuses_listing_category_and_is_only_visible_to_sellers(): void
    {
        $this->seed(SupportCategorySeeder::class);
        $this->seed(ListingRejectionGuideSeeder::class);
        $this->seed(ListingRejectionGuideSeeder::class);
        $this->assertDatabaseCount('support_articles', 1);
        $this->assertSame(1, Category::where('title', 'دلایل رد یا حذف آگهی')->count());
        $this->assertSame(1, Category::where('title', 'ثبت و مدیریت آگهی')->count());
        $article = Article::firstOrFail();
        $this->get(route('support.articles.show', $article))->assertNotFound();

        $seller = User::factory()->create();
        $seller->storefront()->create(['slug' => 'rejection-guide-seller', 'name' => 'فروشگاه آزمون', 'approval_status' => 'approved']);
        $this->actingAs($seller)->get(route('support.articles.show', $article))->assertOk()
            ->assertSee('ثبت و مدیریت آگهی')->assertSee('دلایل رد یا حذف آگهی')->assertSee('آگهی تکراری')
            ->assertSee('چطور مشکل را برطرف کنم؟')->assertSee('آگهی اصلاح‌شده را مجدداً برای بررسی ارسال کنید.');
    }
}
