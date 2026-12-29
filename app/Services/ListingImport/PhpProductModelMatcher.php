<?php

namespace App\Services\ListingImport;

use App\Support\PersianDigits;
use App\Support\PersianSearch;
use Illuminate\Support\Collection;

/** PHP fallback matcher. It intentionally does not depend on RapidFuzz. */
class PhpProductModelMatcher implements ProductModelMatcher
{
    public function rank(string $source, Collection $models): array
    {
        $sourceTokens = $this->tokens($source);
        if ($sourceTokens === []) {
            return [];
        }

        $ranked = [];
        foreach ($models as $model) {
            $best = null;
            foreach (array_unique(array_filter([$model->name, $model->name_en, $model->name_fa, $model->slug])) as $name) {
                $candidateTokens = $this->tokens((string) $name);
                if ($candidateTokens === []) {
                    continue;
                }

                foreach ($this->windows($sourceTokens, count($candidateTokens)) as $window) {
                    $score = $this->similarity(implode('', $candidateTokens), implode('', $window));
                    $offset = $this->sequenceOffset($sourceTokens, $window);
                    $after = $offset === null ? null : ($sourceTokens[$offset + count($window)] ?? null);
                    if ($after !== null && $this->isVariantSuffix($after)
                        && ! in_array($after, $candidateTokens, true)) {
                        $score = max(0, $score - 18);
                    }
                    if ($best === null || $score > $best['score']) {
                        $best = ['model' => $model, 'score' => $score, 'matched_name' => (string) $name];
                    }
                }
            }
            if ($best !== null) {
                $ranked[] = $best;
            }
        }

        usort($ranked, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($ranked, 0, (int) config('listing_import.model_match.candidate_limit', 3));
    }

    /** @return array<int, string> */
    private function tokens(string $value): array
    {
        $value = mb_strtolower(PersianSearch::normalize(PersianDigits::toEnglish($value)));
        preg_match_all('/[\p{L}\p{N}]+/u', $value, $matches);

        return array_values(array_filter($matches[0] ?? [], static fn (string $token): bool => $token !== ''));
    }

    /** @param array<int, string> $tokens
     * @return array<int, array<int, string>>
     */
    private function windows(array $tokens, int $size): array
    {
        $windows = [];
        foreach (array_unique([$size, max(1, $size - 1), $size + 1]) as $windowSize) {
            for ($offset = 0; $offset + $windowSize <= count($tokens); $offset++) {
                $windows[] = array_slice($tokens, $offset, $windowSize);
            }
        }

        return $windows ?: [$tokens];
    }

    /** @param array<int, string> $source
     * @param  array<int, string>  $window
     */
    private function sequenceOffset(array $source, array $window): ?int
    {
        $limit = count($source) - count($window);
        for ($offset = 0; $offset <= $limit; $offset++) {
            if (array_slice($source, $offset, count($window)) === $window) {
                return $offset;
            }
        }

        return null;
    }

    private function isVariantSuffix(string $token): bool
    {
        foreach (['max', 'plus', 'mini', 'ultra', 'pro', 'مکس', 'پلاس', 'مینی', 'اولترا', 'پرو'] as $suffix) {
            if ($token === $suffix || $this->similarity($token, $suffix) >= 67) {
                return true;
            }
        }

        return false;
    }

    private function similarity(string $left, string $right): int
    {
        $leftChars = preg_split('//u', $left, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $rightChars = preg_split('//u', $right, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $length = max(count($leftChars), count($rightChars));
        if ($length === 0) {
            return 0;
        }

        $distance = $this->unicodeLevenshtein($leftChars, $rightChars);

        return max(0, (int) round(100 * (1 - ($distance / $length))));
    }

    /** @param array<int, string> $left
     * @param  array<int, string>  $right
     */
    private function unicodeLevenshtein(array $left, array $right): int
    {
        $previous = range(0, count($right));
        foreach ($left as $i => $leftChar) {
            $current = [$i + 1];
            foreach ($right as $j => $rightChar) {
                $current[$j + 1] = min(
                    $current[$j] + 1,
                    $previous[$j + 1] + 1,
                    $previous[$j] + ($leftChar === $rightChar ? 0 : 1),
                );
            }
            $previous = $current;
        }

        return $previous[count($right)];
    }
}
