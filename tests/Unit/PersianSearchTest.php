<?php

namespace Tests\Unit;

use App\Support\PersianSearch;
use PHPUnit\Framework\TestCase;

class PersianSearchTest extends TestCase
{
    public function test_persian_variants_are_included_in_search_likes(): void
    {
        $likes = PersianSearch::likes('ایفون');

        $this->assertContains('%آیفون%', $likes);
        $this->assertContains('%ایفون%', $likes);
    }

    public function test_persian_search_keeps_english_model_numbers(): void
    {
        $likes = PersianSearch::likes('iPhone 13');

        $this->assertContains('%iPhone 13%', $likes);
    }

    public function test_persian_digits_are_normalized_before_search_variants_are_built(): void
    {
        $this->assertSame('ایفون 13', PersianSearch::normalize('آیفون ۱۳'));
        $this->assertContains('%آیفون 13%', PersianSearch::likes('آیفون ۱۳'));
    }

    public function test_common_typos_are_corrected_before_catalog_matching(): void
    {
        $this->assertSame('iphone', PersianSearch::correction('iphon'));
        $this->assertSame('iphone13', PersianSearch::correction('iphon13'));
        $this->assertSame('سامسونگ', PersianSearch::correction('سامسونگگ'));
        $this->assertContains('%samsung%', PersianSearch::catalogLikes('samsong'));
    }

    public function test_compact_likes_remove_separators_for_space_insensitive_matching(): void
    {
        $this->assertSame('%iphone13%', PersianSearch::compactLike('%iphone 13%'));
        $this->assertSame('%iphone13%', PersianSearch::compactLike('%iphone-13%'));
    }
}
