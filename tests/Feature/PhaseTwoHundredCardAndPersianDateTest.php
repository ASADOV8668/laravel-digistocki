<?php

namespace Tests\Feature;

use App\Support\PersianDate;
use App\Support\ColorPalette;
use Carbon\Carbon;
use Tests\TestCase;

class PhaseTwoHundredCardAndPersianDateTest extends TestCase
{
    public function test_persian_date_helper_formats_humanizes_and_parses_jalali_dates(): void
    {
        $date = Carbon::create(2026, 9, 23, 12);

        $this->assertSame('1405/07/01', PersianDate::format($date));
        $this->assertSame('1 هفته قبل', PersianDate::human(now()->subWeek()));
        $this->assertSame('2026-09-23', PersianDate::parseDate('۱۴۰۵/۰۷/۰۱')->toDateString());
        $this->assertNull(PersianDate::parseDate('تاریخ نادرست'));
    }

    public function test_listing_card_has_reference_layout_and_image_count_badge(): void
    {
        $view = file_get_contents(resource_path('views/components/listing-card.blade.php'));

        $this->assertStringContainsString('favoriteToggle', $view);
        $this->assertStringContainsString('show-notification', file_get_contents(resource_path('js/app.js')));
        $this->assertStringContainsString('listing-placeholder.svg', $view);
        $this->assertStringContainsString('heroicon-o-camera', $view);
        $this->assertStringContainsString('PersianNumber::digits', $view);
        $this->assertStringContainsString('PersianDate::human', $view);
        $this->assertStringNotContainsString('آگهی فعال', $view);
        $this->assertStringNotContainsString("'storage'", $view);
        $this->assertStringNotContainsString('$brandName', $view);
        $this->assertStringNotContainsString('$modelName', $view);
        $this->assertStringContainsString('h-32', $view);
        $this->assertStringNotContainsString('flex h-40', $view);
        $this->assertStringContainsString('listing-card--list flex min-h-[152px]', $view);
        $this->assertStringContainsString('rounded-2xl object-cover', $view);
        $this->assertStringContainsString('right-2 top-2 z-20', $view);
        $this->assertStringContainsString("collect(['color', 'registration_status'])", $view);
        $this->assertStringContainsString('ColorPalette::hex', $view);
        $this->assertStringContainsString('style="background-color: {{ $attribute[\'color\'] }}"', $view);
        $this->assertStringContainsString("'name' => \$value->attribute?->slug === 'color'", $view);
        $this->assertStringContainsString('mt-1 flex flex-col gap-y-0.5', $view);
        $this->assertStringContainsString('text-[10px]', $view);
        $this->assertStringContainsString('{{ $isList ? \'mt-1 pt-1.5\' : \'mt-2 pt-2\' }}', $view);
        $this->assertStringContainsString('mt-1 text-[9px]', $view);
        $this->assertStringContainsString('flex items-center justify-between gap-1', $view);
        $this->assertStringContainsString("PersianNumber::format(\$listing->price) . ' تومان'", $view);
        $this->assertStringNotContainsString('ListingTitle::priceUnit($isEnglishTitle)', $view);
        $this->assertStringContainsString('text-left text-sm', $view);
        $this->assertStringContainsString('images/registration-icon.png', $view);
        $this->assertStringContainsString('class="h-5 w-5 shrink-0 object-contain"', $view);
        $this->assertStringContainsString("in_array(\$attribute['slug'], ['registration_status', 'registered'], true)", $view);
        $this->assertStringContainsString("'وضعیت رجیستری'", $view);
        $this->assertSame('#ea580c', ColorPalette::hex('Cosmic Orange'));
        $this->assertSame('#2563eb', ColorPalette::hex('Deep Blue'));
    }

    public function test_listing_card_does_not_render_the_inline_compare_checkbox(): void
    {
        $view = file_get_contents(resource_path('views/components/listing-card.blade.php'));

        $this->assertStringNotContainsString('listingCompare.ids.includes', $view);
        $this->assertStringNotContainsString('>مقایسه</label>', $view);
        $this->assertStringNotContainsString('دیدن مقایسه', $view);
    }

    public function test_listing_gallery_media_labels_render_below_the_photo(): void
    {
        $view = file_get_contents(resource_path('views/listings/show.blade.php'));

        $this->assertStringNotContainsString('absolute inset-x-4 top-4 z-10', $view);
        $this->assertStringContainsString('mt-2 flex items-center justify-between gap-2 px-1 text-xs text-slate-500', $view);
        $this->assertStringContainsString('data-listing-views', $view);
    }

    public function test_compact_technical_specs_precede_seller_description(): void
    {
        $view = file_get_contents(resource_path('views/listings/show.blade.php'));
        $specsPosition = strpos($view, 'مشخصات فنی');
        $descriptionPosition = strpos($view, 'توضیحات فروشنده');

        $this->assertNotFalse($specsPosition);
        $this->assertNotFalse($descriptionPosition);
        $this->assertLessThan($descriptionPosition, $specsPosition);
        $this->assertStringNotContainsString('<details', $view);
        $this->assertStringContainsString('grid grid-cols-2 gap-1.5', $view);
        $this->assertStringContainsString('text-[9px] leading-4', $view);
    }

    public function test_listing_detail_card_does_not_repeat_title_brand_or_model(): void
    {
        $view = file_get_contents(resource_path('views/listings/show.blade.php'));

        $this->assertStringContainsString('>قیمت</p>', $view);
        $this->assertStringNotContainsString('قیمت پیشنهادی', $view);
        $this->assertStringContainsString('rounded-lg bg-slate-50 p-3', $view);
        $this->assertStringContainsString('text-xl font-black text-primary', $view);
        $this->assertStringNotContainsString('phoneModel->name_fa', $view);
        $this->assertStringNotContainsString('title="{{ $listing->title }}">{{ $listing->title }}</h2>', $view);
        $this->assertStringNotContainsString('text-primary">{{ $listing->brand->name }}</span>', $view);
    }

    public function test_listing_card_overlay_controls_use_requested_size_and_transparency(): void
    {
        $card = file_get_contents(resource_path('views/components/listing-card.blade.php'));
        $compare = file_get_contents(resource_path('views/components/listing-compare-actions.blade.php'));

        $this->assertStringContainsString('left-1 bottom-12', $card);
        $this->assertStringContainsString('left-1 bottom-2', $compare);
        $this->assertStringContainsString('bg-white/50', $card);
        $this->assertStringContainsString('bg-white/50', $compare);
        $this->assertSame(2, substr_count($card, 'h-[18px] w-[18px]'));
        $this->assertStringContainsString('h-[18px] w-[18px]', $compare);
    }

    public function test_admin_filters_use_persian_datepicker_and_server_side_jalali_conversion(): void
    {
        $listings = file_get_contents(resource_path('views/admin/listings/index.blade.php'));
        $reports = file_get_contents(resource_path('views/admin/reports/index.blade.php'));
        $listingController = file_get_contents(app_path('Http/Controllers/Admin/ListingController.php'));

        $this->assertStringContainsString('data-persian-datepicker', $listings);
        $this->assertStringContainsString('data-persian-datepicker', $reports);
        $this->assertStringContainsString('PersianDate::parseDate', $listingController);
        $datepicker = resource_path('vendor/persian-datepicker/persianDatepicker.min.js');
        $this->assertFileExists($datepicker);
        $this->assertStringContainsString('var _fontSize', file_get_contents($datepicker));
    }
}
