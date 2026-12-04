<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Listing;
use App\Models\ListingAttributeValue;
use App\Models\PhoneModel;
use App\Models\SellerStore;
use App\Models\User;
use App\Services\DefaultListingImage;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Sadegh19b\LaravelIranCities\Models\City;
use Sadegh19b\LaravelIranCities\Models\County;
use Sadegh19b\LaravelIranCities\Models\Province;
use Tests\Support\BuildsListingAttributePayload;
use Tests\TestCase;

class DeviceGalleryTest extends TestCase
{
    use BuildsListingAttributePayload;
    use RefreshDatabase;

    public function test_user_can_submit_without_uploading_when_the_model_and_color_have_a_default(): void
    {
        $this->seed(CatalogSeeder::class);
        $province = Province::create(['name' => 'استان تست', 'tel_prefix' => '99']);
        $county = County::create(['name' => 'شهرستان تست', 'province_id' => $province->id]);
        $city = City::create(['name' => 'شهر تست', 'province_id' => $province->id, 'county_id' => $county->id]);
        $user = User::factory()->create();
        SellerStore::create([
            'user_id' => $user->id,
            'slug' => 'gallery-test-store',
            'name' => 'فروشگاه تست',
            'province_id' => $province->id,
            'city_id' => $city->id,
        ]);
        $model = PhoneModel::where('slug', 'iphone-x')->firstOrFail();
        $attributes = $this->requiredAttributeValues($model);
        $attributes[Attribute::where('slug', 'color')->value('id')] = 'نقره‌ای';

        $this->actingAs($user)->post(route('listings.store'), [
            'brand_id' => $model->brand_id,
            'phone_model_id' => $model->id,
            'title' => 'آیفون X نقره‌ای',
            'price' => 1000000,
            'attributes' => $attributes,
        ])->assertSessionHasNoErrors();

        $listing = Listing::where('user_id', $user->id)->firstOrFail();
        $this->assertFalse($listing->images()->exists());
        $this->assertStringEndsWith('/iphone-x/silver.webp', app(DefaultListingImage::class)->forListing($listing));
    }

    public function test_admin_upload_replaces_the_matching_default_with_a_bounded_webp(): void
    {
        $this->seed(CatalogSeeder::class);
        Storage::fake('public');
        $model = PhoneModel::where('slug', 'iphone-x')->firstOrFail();
        $color = Attribute::where('slug', 'color')->firstOrFail();
        $silver = 'نقره‌ای';
        $gallery = app(DefaultListingImage::class);
        $listing = new Listing(['phone_model_id' => $model->id]);
        $listingColor = new ListingAttributeValue(['attribute_id' => $color->id, 'value_string' => $silver]);
        $listingColor->setRelation('attribute', $color);
        $listing->setRelation('attributeValues', collect([$listingColor]));
        $listing->setRelation('phoneModel', $model);

        $this->assertStringEndsWith('/iphone-x/silver.webp', $gallery->forListing($listing));

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $catalog = route('admin.phone-models.index', ['q' => 'iPhone X']);
        $this->get($catalog)->assertOk()->assertSee('silver.webp');
        $this->from($catalog)->put(route('admin.phone-models.images.update', $model), [
            'color' => $silver,
            'image' => UploadedFile::fake()->image('replacement.jpg', 720, 420),
        ])->assertRedirect($catalog);

        $path = $gallery->path($model->id, $silver);
        $stored = Storage::disk('public')->get($path);
        $dimensions = getimagesizefromstring($stored);
        $this->assertSame([640, 640, IMAGETYPE_WEBP], array_slice($dimensions, 0, 3));
        $this->assertLessThanOrEqual(DefaultListingImage::MAX_BYTES, strlen($stored));
        $this->assertStringContainsString('/storage/'.$path, $gallery->forListing($listing));

        $listingColor->value_string = 'آبی';
        $this->assertNull($gallery->forListing($listing));

        $this->from($catalog)->put(route('admin.phone-models.images.update', $model), [
            'image' => UploadedFile::fake()->image('model.jpg', 720, 420),
        ])->assertRedirect($catalog);
        $this->assertStringContainsString('/storage/'.$gallery->path($model->id, ''), $gallery->forListing($listing));

        $this->from($catalog)->delete(route('admin.phone-models.images.destroy', $model), ['color' => $silver])
            ->assertRedirect($catalog);
        Storage::disk('public')->assertMissing($path);
        $this->assertNull($gallery->url($model->id, $silver, $model->slug));

        $oppo = PhoneModel::where('slug', 'reno-8')->firstOrFail();
        $oppoCatalog = route('admin.phone-models.index', ['brand_id' => $oppo->brand_id, 'q' => 'Reno 8']);
        $this->get($oppoCatalog)->assertOk()->assertSee('Reno 8')->assertDontSee('silver.webp');
        $this->from($oppoCatalog)->put(route('admin.phone-models.images.update', $oppo), [
            'image' => UploadedFile::fake()->image('oppo.jpg', 720, 420),
        ])->assertRedirect($oppoCatalog);
        Storage::disk('public')->assertExists($gallery->path($oppo->id, ''));
    }
}
