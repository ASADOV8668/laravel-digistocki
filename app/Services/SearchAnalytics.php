<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\SearchAlias;
use App\Models\SearchAnalyticsEvent;
use App\Models\SearchSynonym;
use App\Support\PersianSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schema;

final class SearchAnalytics
{
    private const EVENTS = ['search_result_clicked', 'listing_viewed', 'phone_number_revealed', 'seller_contact_clicked'];

    public function recordSearch(Request $request, string $query, int $resultCount, array $context = []): ?string
    {
        $query = trim($query);
        $normalized = PersianSearch::normalize($query);
        if ($query === '' || $normalized === '' || mb_strlen($query) > 150 || $this->containsSensitivePattern($query)
            || ! Schema::hasTable('search_analytics_events')) {
            return null;
        }

        $searchId = (string) Str::uuid();
        $attributes = $this->baseAttributes($request, $context);
        [$aliasId, $synonymId] = $this->matchedDictionaryIds($normalized);
        $payload = $attributes + [
            'search_id' => $searchId,
            'query' => $query,
            'normalized_query' => $normalized,
            'result_count' => $resultCount,
            'matched_alias_id' => $aliasId,
            'matched_synonym_id' => $synonymId,
        ];
        SearchAnalyticsEvent::query()->create($payload + ['event_name' => 'search_performed']);
        if ($resultCount === 0) {
            SearchAnalyticsEvent::query()->create($payload + ['event_name' => 'search_no_results']);
        }

        $request->attributes->set('search_analytics_id', $searchId);

        return $searchId;
    }

    public function recordInteraction(Request $request, string $event, ?string $searchId, ?Listing $listing = null): bool
    {
        if (! in_array($event, self::EVENTS, true) || ! $searchId || ! Str::isUuid($searchId)
            || ! Schema::hasTable('search_analytics_events')) {
            return false;
        }

        $source = SearchAnalyticsEvent::query()->where('search_id', $searchId)->where('event_name', 'search_performed')->first();
        if (! $source) {
            return false;
        }

        $duplicate = SearchAnalyticsEvent::query()->where('search_id', $searchId)->where('event_name', $event)
            ->where('listing_id', $listing?->id)->exists();
        if ($duplicate) {
            return true;
        }

        SearchAnalyticsEvent::query()->create([
            'search_id' => $searchId,
            'event_name' => $event,
            'query' => $source->query,
            'normalized_query' => $source->normalized_query,
            'result_count' => $source->result_count,
            'listing_id' => $listing?->id,
            'brand_id' => $listing?->brand_id ?? $source->brand_id,
            'phone_model_id' => $listing?->phone_model_id ?? $source->phone_model_id,
            'matched_alias_id' => $source->matched_alias_id,
            'matched_synonym_id' => $source->matched_synonym_id,
            'province_id' => $listing?->province_id ?? $source->province_id,
            'city_id' => $listing?->city_id ?? $source->city_id,
            'visitor_hash' => $this->visitorHash($request),
            'device_type' => $this->deviceType($request),
            'created_at' => now(),
        ]);

        return true;
    }

    public function baseAttributes(Request $request, array $context = []): array
    {
        return [
            'brand_id' => $context['brand_id'] ?? null,
            'phone_model_id' => $context['phone_model_id'] ?? null,
            'province_id' => $context['province_id'] ?? null,
            'city_id' => $context['city_id'] ?? null,
            'visitor_hash' => $this->visitorHash($request),
            'device_type' => $this->deviceType($request),
        ];
    }

    private function visitorHash(Request $request): ?string
    {
        $visitor = $request->user()?->getAuthIdentifier() ?? $request->session()->getId();
        return $visitor ? hash_hmac('sha256', (string) $visitor, (string) config('app.key')) : null;
    }

    private function deviceType(Request $request): string
    {
        $agent = strtolower((string) $request->userAgent());
        if (preg_match('/ipad|tablet|kindle|silk/', $agent)) {
            return 'tablet';
        }
        if (preg_match('/mobile|android|iphone|ipod/', $agent)) {
            return 'mobile';
        }
        return 'desktop';
    }

    private function containsSensitivePattern(string $query): bool
    {
        return preg_match('/[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}/u', $query) === 1
            || preg_match('/(?:\+?\d[\d\s()-]{8,}\d)/u', $query) === 1;
    }

    /** @return array{0: int|null, 1: int|null} */
    private function matchedDictionaryIds(string $normalized): array
    {
        $aliasId = SearchAlias::query()->where('is_active', true)->orderByDesc('priority')->get(['id', 'term'])
            ->first(fn (SearchAlias $alias): bool => str_contains($normalized, PersianSearch::normalize($alias->term)))?->id;
        $synonymId = SearchSynonym::query()->where('is_active', true)->orderByDesc('priority')->get(['id', 'term', 'synonym'])
            ->first(fn (SearchSynonym $synonym): bool => str_contains($normalized, PersianSearch::normalize($synonym->term))
                || str_contains($normalized, PersianSearch::normalize($synonym->synonym)))?->id;

        return [$aliasId, $synonymId];
    }
}
