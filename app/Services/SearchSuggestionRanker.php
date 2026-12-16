<?php

namespace App\Services;

use App\Support\PersianSearch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Ranks autocomplete suggestions consistently for catalog and storefront search.
 *
 * Search-query popularity is not persisted in the current schema. Until a
 * dedicated analytics source exists, aggregate views of the matching active
 * listings are used as a safe popularity proxy.
 */
final class SearchSuggestionRanker
{
    public function rank(Collection $suggestions, string $term): Collection
    {
        $needles = collect([$term, PersianSearch::correction($term)])
            ->filter(fn ($value): bool => is_string($value) && trim($value) !== '')
            ->map(fn (string $value): string => PersianSearch::compact(PersianSearch::canonicalCatalogTerm($value)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $suggestions
            ->map(function (array $suggestion) use ($needles): array {
                $suggestion['_ranking_score'] = $this->score($suggestion, $needles);

                return $suggestion;
            })
            ->sort(function (array $left, array $right): int {
                $score = $right['_ranking_score'] <=> $left['_ranking_score'];
                if ($score !== 0) {
                    return $score;
                }

                $count = ((int) ($right['count'] ?? 0)) <=> ((int) ($left['count'] ?? 0));
                if ($count !== 0) {
                    return $count;
                }

                $latest = strcmp((string) ($right['latest_listing_at'] ?? ''), (string) ($left['latest_listing_at'] ?? ''));
                if ($latest !== 0) {
                    return $latest;
                }

                return strcmp(mb_strtolower((string) ($left['label'] ?? '')), mb_strtolower((string) ($right['label'] ?? '')));
            })
            ->map(function (array $suggestion): array {
                unset($suggestion['_ranking_score'], $suggestion['latest_listing_at'], $suggestion['global_count'], $suggestion['popularity_views'], $suggestion['is_active']);

                return $suggestion;
            })
            ->values();
    }

    /** @param array<int, string> $needles */
    private function score(array $suggestion, array $needles): int
    {
        $matchScore = 0;
        foreach (['label' => 100, 'secondary' => 85, 'brand' => 70] as $field => $weight) {
            $value = PersianSearch::compact(PersianSearch::canonicalCatalogTerm((string) ($suggestion[$field] ?? '')));
            if ($value === '') {
                continue;
            }

            foreach ($needles as $needle) {
                if ($value === $needle) {
                    $matchScore = max($matchScore, 100000 + $weight);
                } elseif (str_starts_with($value, $needle)) {
                    $matchScore = max($matchScore, 70000 + $weight);
                } elseif (str_contains($value, $needle)) {
                    $matchScore = max($matchScore, 40000 + $weight);
                }
            }
        }

        $count = max(0, (int) ($suggestion['count'] ?? 0));
        $globalCount = max($count, (int) ($suggestion['global_count'] ?? $count));
        $popularityViews = max(0, (int) ($suggestion['popularity_views'] ?? 0));
        $locationRatio = $globalCount > 0 ? min(1, $count / $globalCount) : 0;
        $freshness = $this->freshnessScore($suggestion['latest_listing_at'] ?? null);

        return $matchScore
            + (int) round(log(1 + $count) * 1000)
            + (int) round(log(1 + $popularityViews) * 100)
            + (int) round($locationRatio * 600)
            + $freshness
            + ((bool) ($suggestion['is_active'] ?? true) ? 250 : 0);
    }

    private function freshnessScore(?string $date): int
    {
        if (! $date) {
            return 0;
        }

        try {
            $days = max(0, Carbon::parse($date)->diffInDays(now()));
        } catch (\Throwable) {
            return 0;
        }

        return max(0, 500 - min(500, $days * 10));
    }
}
