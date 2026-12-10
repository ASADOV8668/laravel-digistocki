<?php

namespace App\Search;

final readonly class SearchIntent
{
    /**
     * @param array<int, int> $modelIds
     * @param array<int, string> $attributeFilters
     */
    public function __construct(
        public array $modelIds = [],
        public array $attributeFilters = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->modelIds === [] && $this->attributeFilters === [];
    }
}
