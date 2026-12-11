<?php

namespace App\Services;

use App\Models\Attribute;
use App\Models\Brand;
use App\Models\ListingAttributeValue;
use App\Models\PhoneModel;
use App\Models\SearchDictionaryCandidate;
use App\Support\PersianSearch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

final class SearchDictionaryLearner
{
    private const LEXICON_CACHE_KEY = 'search_dictionary.catalog_lexicon.v1';

    /** Record only misspelled tokens that are close to a real catalog term. */
    public function observe(string $query, int $resultCount): void
    {
        if ($resultCount > 2 || ! Schema::hasTable('search_dictionary_candidates')) {
            return;
        }

        $normalized = PersianSearch::normalize($query);
        if ($normalized === '' || mb_strlen($normalized) > 150 || $this->containsSensitivePattern($normalized)) {
            return;
        }

        $tokens = collect(preg_split('/[^\p{L}\p{N}]+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->filter(fn (string $token): bool => mb_strlen($token) >= 3 && ! preg_match('/^\p{N}+$/u', $token))
            ->unique()
            ->take(8);

        if ($tokens->isEmpty()) {
            return;
        }

        $lexicon = $this->catalogLexicon();
        foreach ($tokens as $token) {
            $matches = collect($lexicon)
                ->map(function (array $entry) use ($token): ?array {
                    $candidate = PersianSearch::normalize($entry['word']);
                    if ($candidate === $token || mb_strlen($candidate) < 3) {
                        return null;
                    }

                    $distance = $this->codepointDistance($token, $candidate);
                    $limit = max(mb_strlen($token), mb_strlen($candidate)) >= 8 ? 2 : 1;
                    if ($distance < 1 || $distance > $limit) {
                        return null;
                    }

                    return $entry + [
                        'term' => $token,
                        'confidence' => max(60, 100 - ($distance * 15) - (abs(mb_strlen($token) - mb_strlen($candidate)) * 5)),
                    ];
                })
                ->filter()
                ->sortByDesc('confidence')
                ->take(3);

            foreach ($matches as $match) {
                $this->storeCandidate($match, $resultCount);
            }
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function catalogLexicon(): array
    {
        return Cache::remember(self::LEXICON_CACHE_KEY, now()->addHour(), function (): array {
            $entries = [];
            $append = function (string $label, array $metadata) use (&$entries): void {
                foreach (preg_split('/[^\p{L}\p{N}]+/u', $label, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $displayWord) {
                    $word = PersianSearch::normalize($displayWord);
                    if (mb_strlen($word) >= 3 && ! preg_match('/^\p{N}+$/u', $word)) {
                        $entries[] = ['word' => $word, 'replacement' => $displayWord] + $metadata;
                    }
                }
            };

            Brand::query()->where('is_active', true)->get(['id', 'name', 'name_en'])->each(function (Brand $brand) use ($append): void {
                foreach ([$brand->name, $brand->name_en] as $label) {
                    if ($label) {
                        $append($label, ['target_type' => 'brand', 'target_id' => $brand->id, 'brand_id' => $brand->id]);
                    }
                }
            });

            PhoneModel::query()->where('is_active', true)->get(['id', 'brand_id', 'name', 'name_fa', 'name_en'])->each(function (PhoneModel $model) use ($append): void {
                foreach ([$model->name, $model->name_fa, $model->name_en] as $label) {
                    if ($label) {
                        $append($label, ['target_type' => 'model', 'target_id' => $model->id, 'brand_id' => $model->brand_id, 'phone_model_id' => $model->id]);
                    }
                }
            });

            Attribute::query()->where('is_active', true)->get(['id', 'options'])->each(function (Attribute $attribute) use ($append): void {
                foreach ((array) $attribute->options as $option) {
                    if (is_scalar($option)) {
                        $append((string) $option, [
                            'target_type' => 'attribute_value', 'target_id' => $attribute->id,
                            'attribute_id' => $attribute->id, 'attribute_value' => (string) $option,
                        ]);
                    }
                }
            });

            ListingAttributeValue::query()
                ->whereNotNull('value_string')
                ->whereHas('attribute', fn ($query) => $query->where('is_active', true))
                ->whereHas('listing', fn ($query) => $query->published())
                ->select(['attribute_id', 'value_string'])
                ->distinct()
                ->limit(3000)
                ->get()
                ->each(function (ListingAttributeValue $value) use ($append): void {
                    $attributeValue = trim((string) $value->value_string);
                    if ($attributeValue !== '') {
                        $append($attributeValue, [
                            'target_type' => 'attribute_value', 'target_id' => $value->attribute_id,
                            'attribute_id' => $value->attribute_id, 'attribute_value' => $attributeValue,
                        ]);
                    }
                });

            return collect($entries)->unique(fn (array $entry): string => implode('|', [
                $entry['word'], $entry['target_type'], $entry['target_id'] ?? '', $entry['attribute_value'] ?? '',
            ]))->take(12000)->values()->all();
        });
    }

    /** @param array<string, mixed> $match */
    private function storeCandidate(array $match, int $resultCount): void
    {
        $term = (string) $match['term'];
        $replacement = (string) $match['replacement'];
        $targetHash = hash('sha256', implode('|', [
            $match['target_type'], $match['target_id'] ?? '', $match['attribute_id'] ?? '', $match['attribute_value'] ?? '',
        ]));
        $identity = [
            'term_hash' => hash('sha256', $term),
            'replacement_hash' => hash('sha256', $replacement),
            'target_hash' => $targetHash,
        ];
        $candidate = SearchDictionaryCandidate::query()->firstOrNew($identity);
        $now = now();
        $candidate->fill([
            'term' => $term,
            'replacement' => $replacement,
            'language' => preg_match('/\p{Arabic}/u', $term) ? 'fa' : (preg_match('/\p{Latin}/u', $term) ? 'en' : 'auto'),
            'target_type' => $match['target_type'],
            'target_id' => $match['target_id'] ?? null,
            'brand_id' => $match['brand_id'] ?? null,
            'phone_model_id' => $match['phone_model_id'] ?? null,
            'attribute_id' => $match['attribute_id'] ?? null,
            'attribute_value' => $match['attribute_value'] ?? null,
            'confidence' => (int) $match['confidence'],
            'search_count' => $candidate->exists ? $candidate->search_count + 1 : 1,
            'result_count' => $resultCount,
            'status' => $candidate->exists ? $candidate->status : 'pending',
            'first_seen_at' => $candidate->first_seen_at ?: $now,
            'last_seen_at' => $now,
        ]);
        $candidate->save();
    }

    private function containsSensitivePattern(string $query): bool
    {
        return preg_match('/[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}/u', $query) === 1
            || preg_match('/(?:\+?\d[\d\s()-]{8,}\d)/u', $query) === 1;
    }

    private function codepointDistance(string $left, string $right): int
    {
        $a = mb_str_split($left);
        $b = mb_str_split($right);
        $previous = range(0, count($b));

        foreach ($a as $i => $charA) {
            $current = [$i + 1];
            foreach ($b as $j => $charB) {
                $current[$j + 1] = min(
                    $current[$j] + 1,
                    $previous[$j + 1] + 1,
                    $previous[$j] + ($charA === $charB ? 0 : 1),
                );
            }
            $previous = $current;
        }

        return $previous[count($b)];
    }
}
