<?php

namespace App\Contracts;

use App\Search\SearchIntent;

interface SearchEngine
{
    public function interpret(string $query): ?SearchIntent;
}
