<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\PhoneModel;
use App\Models\SearchAnalyticsEvent;
use App\Models\SearchAlias;
use App\Models\SearchDictionaryCandidate;
use App\Models\SearchSynonym;
use App\Support\PersianDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Sadegh19b\LaravelIranCities\Models\City;
use Sadegh19b\LaravelIranCities\Models\Province;

class SearchAnalyticsController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->canAccessAdminArea('search'), 403);
        abort_unless(Schema::hasTable('search_analytics_events'), 503, 'گزارش تحلیل جستجو هنوز آماده نیست.');

        $period = in_array($request->input('period'), ['today', 'yesterday', '7d', '30d', 'custom'], true)
            ? $request->input('period') : '7d';
        $dateFrom = $period === 'custom' ? PersianDate::parseDate($request->input('date_from')) : null;
        $dateTo = $period === 'custom' ? PersianDate::parseDate($request->input('date_to')) : null;
        $now = CarbonImmutable::now();
        [$start, $end] = match ($period) {
            'today' => [$now->startOfDay(), $now->endOfDay()],
            'yesterday' => [$now->subDay()->startOfDay(), $now->subDay()->endOfDay()],
            '30d' => [$now->subDays(29)->startOfDay(), $now->endOfDay()],
            'custom' => [($dateFrom ?: $now->subDays(6))->startOfDay(), ($dateTo ?: $now)->endOfDay()],
            default => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
        };

        $filters = $request->only(['province_id', 'city_id', 'brand_id', 'phone_model_id']);
        $applyFilters = fn ($query) => $query
            ->when($request->integer('province_id'), fn ($q, $id) => $q->where('province_id', $id))
            ->when($request->integer('city_id'), fn ($q, $id) => $q->where('city_id', $id))
            ->when($request->integer('brand_id'), fn ($q, $id) => $q->where('brand_id', $id))
            ->when($request->integer('phone_model_id'), fn ($q, $id) => $q->where('phone_model_id', $id));
        $base = fn () => $applyFilters(SearchAnalyticsEvent::query())->whereBetween('created_at', [$start, $end]);

        $searches = (clone $base())->where('event_name', 'search_performed');
        $totalSearches = (clone $searches)->count();
        $noResults = (clone $base())->where('event_name', 'search_no_results')->distinct('search_id')->count('search_id');
        $uniqueVisitors = (clone $searches)->whereNotNull('visitor_hash')->distinct('visitor_hash')->count('visitor_hash');
        $successRate = $totalSearches ? round((($totalSearches - $noResults) / $totalSearches) * 100, 1) : 0;
        $previousStart = $start->subSeconds($end->diffInSeconds($start) + 1);
        $previousCount = $applyFilters(SearchAnalyticsEvent::query())->where('event_name', 'search_performed')
            ->whereBetween('created_at', [$previousStart, $start->subSecond()])->count();
        $changeRate = $previousCount ? round((($totalSearches - $previousCount) / $previousCount) * 100, 1) : null;

        $daily = (clone $base())->where('event_name', 'search_performed')->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')->orderBy('day')->get();
        $topQueries = (clone $base())->whereIn('event_name', ['search_performed', 'search_no_results'])
            ->selectRaw('normalized_query, MAX(query) as query, COUNT(DISTINCT search_id) as searches, MAX(result_count) as result_count')
            ->groupBy('normalized_query')->orderByDesc('searches')->limit(12)->get();
        $noResultQueries = (clone $base())->where('event_name', 'search_no_results')
            ->selectRaw('normalized_query, MAX(query) as query, COUNT(DISTINCT search_id) as searches')
            ->groupBy('normalized_query')->orderByDesc('searches')->limit(12)->get();

        $funnelEvents = ['search_performed', 'listing_viewed', 'search_result_clicked', 'phone_number_revealed', 'seller_contact_clicked'];
        $funnel = collect($funnelEvents)->mapWithKeys(fn (string $event) => [$event => (clone $base())
            ->where('event_name', $event)->distinct('search_id')->count('search_id')]);

        $geoDemand = (clone $base())->where('event_name', 'search_performed')->whereNotNull('province_id')
            ->selectRaw('province_id, city_id, COUNT(*) as searches')
            ->groupBy('province_id', 'city_id')->orderByDesc('searches')->limit(12)->get()
            ->map(function ($row): array {
                return ['location' => City::query()->whereKey($row->city_id)->value('name')
                    ?: Province::query()->whereKey($row->province_id)->value('name') ?: 'نامشخص', 'searches' => (int) $row->searches];
            });

        $opportunities = (clone $base())->where('event_name', 'search_performed')->whereNotNull('phone_model_id')
            ->selectRaw('brand_id, phone_model_id, COUNT(*) as demand')
            ->groupBy('brand_id', 'phone_model_id')->orderByDesc('demand')->limit(20)->get()
            ->map(function ($row) use ($base): array {
                $supply = \App\Models\Listing::query()->published()->where('phone_model_id', $row->phone_model_id)->count();
                $model = PhoneModel::query()->with('brand')->find($row->phone_model_id);
                return ['name' => $model ? (($model->brand?->name ?? '').' · '.($model->name_fa ?: $model->name)) : 'مدل حذف‌شده',
                    'demand' => (int) $row->demand, 'supply' => $supply, 'gap' => max(0, (int) $row->demand - ($supply * 10))];
            })->filter(fn (array $row) => $row['gap'] > 0)->take(8)->values();

        $deviceStats = (clone $base())->where('event_name', 'search_performed')->selectRaw('device_type, COUNT(*) as total')
            ->groupBy('device_type')->pluck('total', 'device_type');
        $repeatSearches = $totalSearches - (clone $searches)->whereNotNull('visitor_hash')->distinct('visitor_hash')->count('visitor_hash');
        $currentVisitors = (clone $searches)->whereNotNull('visitor_hash')->distinct()->pluck('visitor_hash');
        $previousVisitors = $applyFilters(SearchAnalyticsEvent::query())->where('event_name', 'search_performed')
            ->where('created_at', '<', $start)->whereNotNull('visitor_hash')->distinct()->pluck('visitor_hash');
        $returningVisitors = $currentVisitors->intersect($previousVisitors)->count();
        $avgTimeToResult = \Illuminate\Support\Facades\DB::table('search_analytics_events as searches')
            ->join('search_analytics_events as views', function ($join): void {
                $join->on('views.search_id', '=', 'searches.search_id')->where('views.event_name', '=', 'listing_viewed');
            })
            ->where('searches.event_name', 'search_performed')->whereBetween('searches.created_at', [$start, $end])
            ->when($request->integer('province_id'), fn ($q, $id) => $q->where('searches.province_id', $id))
            ->when($request->integer('city_id'), fn ($q, $id) => $q->where('searches.city_id', $id))
            ->selectRaw('AVG(GREATEST(0, TIMESTAMPDIFF(SECOND, searches.created_at, views.created_at))) as seconds')
            ->value('seconds');
        $dictionaryUsage = (clone $base())->where('event_name', 'search_performed')
            ->where(fn ($query) => $query->whereNotNull('matched_alias_id')->orWhereNotNull('matched_synonym_id'))
            ->get(['matched_alias_id', 'matched_synonym_id', 'result_count']);
        $dictionaryPerformance = collect([
            ...$dictionaryUsage->whereNotNull('matched_alias_id')->groupBy('matched_alias_id')->map(function ($events, $id): array {
                $label = SearchAlias::query()->whereKey($id)->value('term') ?: 'نام جایگزین حذف‌شده';
                return ['type' => 'نام جایگزین', 'label' => $label, 'uses' => $events->count(), 'success' => $events->where('result_count', '>', 0)->count()];
            })->values()->all(),
            ...$dictionaryUsage->whereNotNull('matched_synonym_id')->groupBy('matched_synonym_id')->map(function ($events, $id): array {
                $synonym = SearchSynonym::query()->find($id);
                return ['type' => 'مترادف', 'label' => $synonym ? $synonym->term.' ↔ '.$synonym->synonym : 'مترادف حذف‌شده', 'uses' => $events->count(), 'success' => $events->where('result_count', '>', 0)->count()];
            })->values()->all(),
        ])->sortByDesc('uses')->take(8)->values();
        $dictionaryStats = Schema::hasTable('search_dictionary_candidates')
            ? SearchDictionaryCandidate::query()->whereBetween('last_seen_at', [$start, $end])
                ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')
            : collect();
        $alerts = collect();
        if ($totalSearches > 0 && ($noResults / $totalSearches) >= 0.15) {
            $alerts->push(['level' => 'warning', 'text' => 'سهم جستجوهای بدون نتیجه از ۱۵٪ بیشتر شده؛ عبارت‌های پرتکرار را بررسی کنید.']);
        }
        if ($totalSearches >= 10 && $successRate < 75) {
            $alerts->push(['level' => 'error', 'text' => 'نرخ موفقیت جستجو کمتر از ۷۵٪ است؛ کیفیت کاتالوگ و قواعد جستجو را بررسی کنید.']);
        }
        if ($opportunities->isNotEmpty()) {
            $alerts->push(['level' => 'info', 'text' => 'برای چند مدل، تقاضای ثبت‌شده نسبت به عرضهٔ فعال بالاست؛ فهرست فرصت‌های فروش را ببینید.']);
        }

        return view('admin.search-analytics.index', [
            'period' => $period, 'filters' => $filters, 'start' => $start, 'end' => $end,
            'totalSearches' => $totalSearches, 'noResults' => $noResults, 'uniqueVisitors' => $uniqueVisitors,
            'successRate' => $successRate, 'changeRate' => $changeRate, 'daily' => $daily,
            'topQueries' => $topQueries, 'noResultQueries' => $noResultQueries, 'funnel' => $funnel,
            'geoDemand' => $geoDemand, 'opportunities' => $opportunities, 'deviceStats' => $deviceStats,
            'repeatSearches' => max(0, $repeatSearches), 'returningVisitors' => $returningVisitors,
            'newVisitors' => max(0, $uniqueVisitors - $returningVisitors), 'avgTimeToResult' => (int) round((float) $avgTimeToResult),
            'dictionaryStats' => $dictionaryStats, 'dictionaryPerformance' => $dictionaryPerformance, 'alerts' => $alerts,
            'provinces' => Province::query()->orderBy('name')->get(['id', 'name']),
            'cities' => City::query()->when($request->integer('province_id'), fn ($q, $id) => $q->where('province_id', $id))->orderBy('name')->get(['id', 'name', 'province_id']),
            'brands' => Brand::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'models' => PhoneModel::query()->where('is_active', true)->when($request->integer('brand_id'), fn ($q, $id) => $q->where('brand_id', $id))->orderBy('name')->get(['id', 'name', 'name_fa', 'brand_id']),
            'attributes' => Attribute::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name']),
        ]);
    }
}
