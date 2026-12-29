<?php

namespace Tests\Unit;

use App\Models\PhoneModel;
use App\Services\ListingImport\Parsers\UnifiedParser;
use App\Services\ListingImport\PhpProductModelMatcher;
use Illuminate\Support\Collection;
use Tests\TestCase;

class PhpProductModelMatcherTest extends TestCase
{
    public function test_it_ranks_a_persian_digit_typo_against_catalog_model_names(): void
    {
        $proMax = new PhoneModel(['name_en' => 'iPhone 13 Pro Max', 'name_fa' => 'آیفون ۱۳ پرو مکس']);
        $pro = new PhoneModel(['name_en' => 'iPhone 13 Pro', 'name_fa' => 'آیفون ۱۳ پرو']);

        $ranked = (new PhpProductModelMatcher)->rank('آیفون ۱۳ پرو مکس', new Collection([$pro, $proMax]));

        $this->assertSame($proMax, $ranked[0]['model']);
        $this->assertSame(100, $ranked[0]['score']);
    }

    public function test_it_returns_no_candidate_for_empty_source(): void
    {
        $model = new PhoneModel(['name_en' => 'iPhone 13 Pro Max']);

        $this->assertSame([], (new PhpProductModelMatcher)->rank('   ', new Collection([$model])));
    }

    public function test_unified_parser_applies_store_price_unit_and_explicit_units_override_it(): void
    {
        $parser = new UnifiedParser([], 'thousand_toman');
        $rows = $parser->parse("iPhone 13 Pro 256GB\n💰68.500\niPhone 14 128GB\n💰48 میلیون تومان")['items'];

        $this->assertCount(2, $rows);
        $this->assertSame(68500000, $rows[0]['price']);
        $this->assertSame(48000000, $rows[1]['price']);
    }
}
