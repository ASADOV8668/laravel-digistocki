<?php

namespace App\Services;

use App\Contracts\SearchEngine;
use App\Models\Attribute;
use App\Models\PhoneModel;
use App\Models\SearchAlias;
use App\Models\SearchSynonym;
use App\Search\SearchIntent;
use App\Support\PersianSearch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

final class MySqlSearchEngine implements SearchEngine
{
    public function interpret(string $query): ?SearchIntent
    {
        $query = trim($query);
        if ($query === '' || mb_strlen($query) > 160) {
            return null;
        }

        $forms = $this->queryForms($query);
        $attributeMatches = $this->matchAttributes($forms);
        $remainingForms = $this->removeAttributeMatches($forms, $attributeMatches);
        $modelIds = $this->matchModels($remainingForms);

        if ($modelIds === [] && $attributeMatches === []) {
            return null;
        }

        if ($modelIds === [] && collect($remainingForms)->contains(fn (string $form): bool => trim($form) !== '')) {
            return null;
        }

        return new SearchIntent($modelIds, $attributeMatches);
    }

    /** @return array<int, string> */
    private function queryForms(string $query): array
    {
        $forms = collect([$query]);

        if (Schema::hasTable('search_aliases')) {
            SearchAlias::query()->where('is_active', true)->whereNull('attribute_id')->orderByDesc('priority')
                ->get(['term', 'replacement'])
                ->each(fn (SearchAlias $alias) => $this->appendReplacement($forms, $alias->term, $alias->replacement));
        }
        if (Schema::hasTable('search_synonyms')) {
            SearchSynonym::query()->where('is_active', true)->whereNull('attribute_id')->orderByDesc('priority')
                ->get(['term', 'synonym'])
                ->each(function (SearchSynonym $synonym) use ($forms): void {
                    $this->appendReplacement($forms, $synonym->term, $synonym->synonym);
                    $this->appendReplacement($forms, $synonym->synonym, $synonym->term);
                });
        }

        return $forms->map(fn (string $form): string => PersianSearch::canonicalCatalogTerm($form))
            ->filter()->unique()->values()->all();
    }

    /** @return array<int, string> */
    private function matchAttributes(array $forms): array
    {
        $attributes = Attribute::query()
            ->where('is_active', true)
            ->where('is_filterable', true)
            ->with(['modelAttributes', 'optionRestrictions'])
            ->orderBy('sort_order')
            ->get();
        $aliases = Schema::hasTable('search_aliases')
            ? SearchAlias::query()->where('is_active', true)->whereNotNull('attribute_id')->orderByDesc('priority')->get()
            : collect();
        $synonyms = Schema::hasTable('search_synonyms')
            ? SearchSynonym::query()->where('is_active', true)->whereNotNull('attribute_id')->orderByDesc('priority')->get()
            : collect();

        $matches = [];
        foreach ($attributes as $attribute) {
            $options = collect($attribute->options ?? [])
                ->merge($attribute->modelAttributes->flatMap(fn ($modelAttribute) => $modelAttribute->custom_options ?? []))
                ->map(fn ($option): string => trim((string) $option))
                ->filter()->unique()->values();
            if ($options->isEmpty()) {
                continue;
            }

            $attributeAliases = $aliases->where('attribute_id', $attribute->id);
            $attributeSynonyms = $synonyms->where('attribute_id', $attribute->id);
            $candidates = $options->flatMap(function (string $option) use ($attributeAliases, $attributeSynonyms): array {
                $terms = collect([$option]);
                $attributeAliases->filter(fn (SearchAlias $alias): bool =>
                    $this->sameValue($alias->attribute_value, $option) || $this->sameValue($alias->replacement, $option))
                    ->each(function (SearchAlias $alias) use ($terms, $option): void {
                        $terms->push($alias->term, $alias->replacement, $alias->attribute_value, $option);
                    });
                $attributeSynonyms->filter(fn (SearchSynonym $synonym): bool =>
                    $this->sameValue($synonym->attribute_value, $option)
                    || $this->sameValue($synonym->term, $option)
                    || $this->sameValue($synonym->synonym, $option))
                    ->each(function (SearchSynonym $synonym) use ($terms, $option): void {
                        $terms->push($synonym->term, $synonym->synonym, $synonym->attribute_value, $option);
                    });

                return $terms->filter()->map(fn ($term): array => ['value' => $option, 'term' => PersianSearch::canonicalCatalogTerm((string) $term)])->all();
            })->unique(fn (array $candidate): string => $candidate['value'].'|'.$candidate['term']);

            $attributeCandidates = [];
            foreach ($candidates as $candidate) {
                foreach ($forms as $form) {
                    if ($this->containsPhrase($form, $candidate['term'])) {
                        $attributeCandidates[] = [
                            'sort' => (int) $attribute->sort_order,
                            'value' => $candidate['value'],
                            'phrase' => $candidate['term'],
                            'length' => mb_strlen($candidate['term']),
                        ];
                    }
                }
            }
            if ($attributeCandidates !== []) {
                usort($attributeCandidates, fn (array $left, array $right): int => $right['length'] <=> $left['length'] ?: $left['sort'] <=> $right['sort']);
                $matches[(int) $attribute->id] = [
                    'value' => $attributeCandidates[0]['value'],
                    'phrase' => $attributeCandidates[0]['phrase'],
                ];
            }
        }

        // A numeric token can be a storage size, RAM, or another numeric
        // attribute. Keep the highest-priority catalog attribute for the same
        // phrase so one number does not accidentally filter multiple fields.
        $selected = [];
        foreach ($forms as $form) {
            $phraseOwners = [];
            foreach ($attributes as $attribute) {
                if (! array_key_exists((int) $attribute->id, $matches)) {
                    continue;
                }
                $phrase = $matches[(int) $attribute->id]['phrase'];
                if ($this->containsPhrase($form, $phrase)) {
                    $phraseOwners[$phrase][] = $attribute;
                }
            }
            foreach ($phraseOwners as $owners) {
                usort($owners, function (Attribute $left, Attribute $right): int {
                    $leftStorage = $left->slug === 'storage' ? 0 : 1;
                    $rightStorage = $right->slug === 'storage' ? 0 : 1;

                    return $leftStorage <=> $rightStorage ?: $left->sort_order <=> $right->sort_order;
                });
                $selected[(int) $owners[0]->id] = $matches[(int) $owners[0]->id]['value'];
            }
        }

        return $selected;
    }

    /** @param array<int, string> $forms @param array<int, string> $attributeMatches @return array<int, string> */
    private function removeAttributeMatches(array $forms, array $attributeMatches): array
    {
        if ($attributeMatches === []) {
            return $forms;
        }

        $phrases = collect($attributeMatches)->flatMap(function (string $value, int $attributeId): array {
            $terms = collect([$value]);
            if (Schema::hasTable('search_aliases')) {
                SearchAlias::query()->where('is_active', true)->where('attribute_id', $attributeId)->get(['term', 'replacement', 'attribute_value'])
                    ->filter(fn (SearchAlias $alias): bool => $this->sameValue($alias->attribute_value, $value) || $this->sameValue($alias->replacement, $value))
                    ->each(fn (SearchAlias $alias) => $terms->push($alias->term, $alias->replacement, $alias->attribute_value));
            }
            if (Schema::hasTable('search_synonyms')) {
                SearchSynonym::query()->where('is_active', true)->where('attribute_id', $attributeId)->get(['term', 'synonym', 'attribute_value'])
                    ->filter(fn (SearchSynonym $synonym): bool => $this->sameValue($synonym->attribute_value, $value) || $this->sameValue($synonym->term, $value) || $this->sameValue($synonym->synonym, $value))
                    ->each(fn (SearchSynonym $synonym) => $terms->push($synonym->term, $synonym->synonym, $synonym->attribute_value));
            }

            return $terms->filter()->map(fn ($term): string => trim(PersianSearch::canonicalCatalogTerm((string) $term)))->all();
        })->filter()->unique()->sortByDesc(fn (string $phrase): int => mb_strlen($phrase))->values();

        return collect($forms)->map(function (string $form) use ($phrases): string {
            foreach ($phrases as $phrase) {
                $form = $this->removePhrase($form, $phrase);
            }

            return trim(preg_replace('/\s+/u', ' ', $form) ?: $form);
        })->unique()->values()->all();
    }

    /** @param array<int, string> $forms @return array<int, int> */
    private function matchModels(array $forms): array
    {
        $modelForms = collect($forms)
            ->map(fn (string $form): array => preg_split('/\s+/u', trim($form), -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->filter(fn (array $tokens): bool => $tokens !== []);
        if ($modelForms->isEmpty()) {
            return [];
        }

        $models = PhoneModel::query()->where('is_active', true)->with(['brand', 'series'])->get();

        return $models->filter(function (PhoneModel $model) use ($modelForms): bool {
            $catalogName = PersianSearch::canonicalCatalogTerm(implode(' ', array_filter([
                $model->name, $model->name_fa, $model->name_en,
                $model->brand?->name, $model->brand?->name_en,
                $model->series?->name, $model->series?->name_fa, $model->series?->name_en,
            ])));
            $catalogTokens = preg_split('/\s+/u', $catalogName, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            return $modelForms->contains(fn (array $terms): bool => collect($terms)->every(
                fn (string $term): bool => in_array($term, $catalogTokens, true),
            ));
        })->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
    }

    private function appendReplacement(Collection $forms, ?string $needle, ?string $replacement): void
    {
        if (! $needle || ! $replacement || $forms->count() >= 64) {
            return;
        }
        $pattern = '/(?<![\pL\pN])'.preg_quote(PersianSearch::normalize($needle), '/').'(?![\pL\pN])/iu';
        foreach ($forms->all() as $form) {
            if ($forms->count() >= 64) {
                break;
            }
            if (preg_match($pattern, PersianSearch::normalize($form)) === 1) {
                $forms->push(preg_replace($pattern, $replacement, $form) ?: $form);
            }
        }
    }

    private function sameValue(?string $left, ?string $right): bool
    {
        return $left !== null && $right !== null
            && PersianSearch::canonicalCatalogTerm($left) === PersianSearch::canonicalCatalogTerm($right);
    }

    private function containsPhrase(string $form, string $phrase): bool
    {
        $phrase = trim($phrase);
        if ($phrase === '') {
            return false;
        }

        return preg_match('/(?:^|\s)'.preg_quote($phrase, '/').'(?=\s|$)/u', $form) === 1;
    }

    private function removePhrase(string $form, string $phrase): string
    {
        return preg_replace('/(?:^|\s)'.preg_quote(trim($phrase), '/').'(?=\s|$)/u', ' ', $form) ?: $form;
    }
}
