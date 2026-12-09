<?php

namespace Tests\Unit;

use App\Services\SearchSuggestionRanker;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class SearchSuggestionRankerTest extends TestCase
{
    public function test_exact_match_beats_a_more_popular_partial_match(): void
    {
        $suggestions = (new SearchSuggestionRanker)->rank(new Collection([
            ['label' => 'iPhone 13 Pro', 'secondary' => 'iPhone 13 Pro', 'count' => 200],
            ['label' => 'iPhone 13', 'secondary' => 'iPhone 13', 'count' => 1],
        ]), 'iPhone 13');

        $this->assertSame('iPhone 13', $suggestions->first()['label']);
    }

    public function test_listing_count_breaks_a_tie_between_equally_matching_suggestions(): void
    {
        $suggestions = (new SearchSuggestionRanker)->rank(new Collection([
            ['label' => 'Galaxy S23 Ultra', 'secondary' => 'Galaxy S23 Ultra', 'count' => 1],
            ['label' => 'Galaxy S23 Plus', 'secondary' => 'Galaxy S23 Plus', 'count' => 20],
        ]), 'Galaxy S23');

        $this->assertSame('Galaxy S23 Plus', $suggestions->first()['label']);
    }
}
