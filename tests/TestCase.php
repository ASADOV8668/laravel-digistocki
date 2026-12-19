<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function publishStoreTerms(): \App\Models\StoreTermsVersion
    {
        $terms = \App\Models\StoreTermsVersion::current()
            ?? \App\Models\StoreTermsVersion::query()->whereNull('published_at')->firstOrFail();
        if (! $terms->published_at) {
            $terms->update(['published_at' => now()]);
        }

        return $terms;
    }
}
