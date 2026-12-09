<?php

namespace App\Services;

use App\Models\SearchAlias;
use App\Models\SearchSynonym;
use Illuminate\Support\Facades\Schema;

final class SearchQueryExpander
{
    /** @return array<int, string> */
    public function expand(string $term): array
    {
        $terms = collect([trim($term)]);
        if ($terms->first() === '') {
            return [];
        }

        if (Schema::hasTable('search_aliases')) {
            SearchAlias::query()->where('is_active', true)->orderByDesc('priority')->get(['term', 'replacement'])->each(function (SearchAlias $alias) use ($terms): void {
                $this->appendReplacement($terms, (string) $alias->term, (string) $alias->replacement);
            });
        }
        if (Schema::hasTable('search_synonyms')) {
            SearchSynonym::query()->where('is_active', true)->orderByDesc('priority')->get(['term', 'synonym'])->each(function (SearchSynonym $synonym) use ($terms): void {
                $this->appendReplacement($terms, (string) $synonym->term, (string) $synonym->synonym);
                $this->appendReplacement($terms, (string) $synonym->synonym, (string) $synonym->term);
            });
        }

        return $terms->map(fn (string $value): string => trim($value))->filter()->unique()->values()->all();
    }

    private function appendReplacement($terms, string $needle, string $replacement): void
    {
        if ($needle === '' || $replacement === '') {
            return;
        }

        foreach ($terms->all() as $term) {
            if (mb_stripos($term, $needle) === false) {
                continue;
            }
            $terms->push(str_ireplace($needle, $replacement, $term));
        }
    }
}
