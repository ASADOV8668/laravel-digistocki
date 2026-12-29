<?php

namespace App\Services\ListingImport;

use App\Models\PhoneModel;
use Illuminate\Support\Collection;

interface ProductModelMatcher
{
    /**
     * Return ranked, explainable candidates. Scores express string similarity,
     * not the probability that a candidate is correct.
     *
     * @param  Collection<int, PhoneModel>  $models
     * @return array<int, array{model: PhoneModel, score: int, matched_name: string}>
     */
    public function rank(string $source, Collection $models): array;
}
