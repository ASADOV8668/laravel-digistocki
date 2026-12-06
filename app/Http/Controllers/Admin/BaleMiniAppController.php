<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\PhoneModel;
use App\Models\Report;
use App\Models\SellerStore;
use App\Notifications\ListingStatusNotification;
use App\Services\BaleBot;
use App\Services\ListingRules;
use App\Services\ReportRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BaleMiniAppController extends Controller
{
    private const REASONS = [
        'photo' => 'عکس آگهی نامناسب است.',
        'details' => 'اطلاعات آگهی ناقص است.',
        'duplicate' => 'آگهی تکراری است.',
    ];

    public function dashboard(Request $request, BaleBot $bot, DashboardController $dashboard)
    {
        $this->authorizeConnection($request, $bot);

        if ($request->hasAny(['listing', 'q', 'device', 'date', 'page', 'history_page'])) {
            return redirect()->route('admin.bale.mini.queue', $this->filters($request) + $request->only(['page', 'history_page']));
        }

        return response(app()->call([$dashboard, "__invoke"]))->header('Cache-Control', 'private, no-store');
    }

    public function panel(Request $request, string $section, BaleBot $bot)
    {
        $this->authorizeConnection($request, $bot);

        $controller = match ($section) {
            'listings' => ListingController::class,
            'reports' => ReportController::class,
            'stores' => StorefrontController::class,
        };

        return response(app()->call([app($controller), 'index']))->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request, BaleBot $bot)
    {
        $this->authorizeConnection($request, $bot);

        $filters = $this->filters($request);
        $pending = $this->pending($filters);
        $today = now('Asia/Tehran')->startOfDay();
        $historyColumns = ['listing_id', 'admin_id', 'action', 'reason', 'created_at'];
        $history = DB::table('bale_mini_reviews')->select($historyColumns)
            ->unionAll(DB::table('bale_admin_actions')->select($historyColumns));

        return response()->view('admin.bale-mini-app', [
            'listings' => $pending->with(['images.media', 'brand', 'phoneModel', 'province', 'city', 'attributeValues.attribute'])
                ->when($filters['listing'] ?? null, fn (Builder $query, $id) => $query->whereKey($id))
                ->oldest('id')->paginate(8)->withQueryString(),
            'inbox' => $this->inboxCounts(),
            'filters' => $filters,
            'devices' => PhoneModel::DEVICE_TYPES,
            'reasons' => self::REASONS,
            'history' => DB::query()->fromSub($history, 'reviews')
                ->leftJoin('users', 'reviews.admin_id', '=', 'users.id')
                ->leftJoin('listings', 'reviews.listing_id', '=', 'listings.id')
                ->select('reviews.*', 'users.name as admin_name', 'listings.title as listing_title')
                ->latest('reviews.created_at')->orderByDesc('reviews.listing_id')
                ->simplePaginate(10, pageName: 'history_page')->withQueryString(),
            'newListings' => Listing::where('created_at', '>=', $today->copy()->setTimezone(config('app.timezone')))
                ->where('created_at', '<', $today->copy()->addDay()->setTimezone(config('app.timezone')))->count(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function reports(Request $request, BaleBot $bot, ReportRules $rules)
    {
        $this->authorizeConnection($request, $bot);
        $filters = $request->validate(['status' => ['nullable', Rule::in(['open', ...array_keys(ReportRules::STATUSES)])]]);
        $status = $filters['status'] ?? 'open';
        $reports = Report::query()->with('listing')
            ->when($status === 'open', fn ($query) => $query->whereIn('status', ['pending', 'reviewed']),
                fn ($query) => $query->where('status', $status))
            ->oldest('id')->paginate(8)->withQueryString();
        $updates = DB::table('bale_mini_report_updates as updates')
            ->leftJoin('users', 'users.id', '=', 'updates.admin_id')
            ->whereIn('updates.report_id', $reports->getCollection()->modelKeys())
            ->select('updates.*', 'users.name as admin_name')->latest('updates.id')->get()->groupBy('report_id');

        return response()->view('admin.bale-mini-reports', [
            'inbox' => $this->inboxCounts(),
            'reports' => $reports,
            'updates' => $updates,
            'rules' => $rules,
            'statuses' => ReportRules::STATUSES,
            'status' => $status,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function updateReport(Request $request, string $report, BaleBot $bot, ReportRules $rules)
    {
        DB::transaction(function () use ($request, $report, $bot, $rules) {
            $this->authorizeConnection($request, $bot, lock: true);
            $item = Report::query()->lockForUpdate()->findOrFail($report);
            $data = $request->validateWithBag('report_'.$item->id, [
                'expected_status' => ['required', Rule::in(array_keys(ReportRules::STATUSES))],
                'status' => ['required', Rule::in(array_keys(ReportRules::STATUSES))],
                'note' => ['required', 'string', 'max:1000'],
            ]);

            abort_unless($item->status === $data['expected_status'], 409, 'وضعیت گزارش تغییر کرده است. صفحه را دوباره باز کنید.');
            abort_unless($item->status !== $data['status'] && $rules->canTransition($item, $data['status']), 422, 'تغییر به این وضعیت مجاز نیست.');

            $item->update(['status' => $data['status']]);
            DB::table('bale_mini_report_updates')->insert([
                'report_id' => $item->id,
                'admin_id' => $request->user()->id,
                'previous_status' => $data['expected_status'],
                'status' => $data['status'],
                'note' => $data['note'],
                'created_at' => now(),
            ]);
        }, 3);

        return redirect()->route('admin.bale.mini.reports')->with('status', 'نتیجهٔ رسیدگی به گزارش ثبت شد.');
    }

    public function stores(Request $request, BaleBot $bot)
    {
        $this->authorizeConnection($request, $bot);

        return response()->view('admin.bale-mini-stores', [
            'inbox' => $this->inboxCounts(),
            'stores' => SellerStore::where('approval_status', 'pending')->oldest('id')->paginate(8),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function inboxCounts(): array
    {
        return [
            'listings' => Listing::where('status', ListingStatus::Pending)->count(),
            'reports' => Report::whereIn('status', ['pending', 'reviewed'])->count(),
            'stores' => SellerStore::where('approval_status', 'pending')->count(),
        ];
    }

    public function review(Request $request, string $listing, string $action, BaleBot $bot, ListingRules $rules)
    {
        $filters = $this->filters($request);
        DB::transaction(function () use ($request, $listing, $action, $bot, $rules) {
            $this->authorizeConnection($request, $bot, lock: true);
            $item = Listing::query()->lockForUpdate()->findOrFail($listing);
            $this->authorize($action, $item);

            abort_unless($item->status === ListingStatus::Pending, 409, 'این آگهی قبلاً بررسی شده است.');

            $reason = null;
            if ($action === 'reject') {
                $preset = $request->input('reason_preset');
                $reason = is_string($preset) ? (self::REASONS[$preset] ?? null) : null;
                $reason ??= $request->validateWithBag('reject_'.$item->id, [
                    'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
                ])['rejection_reason'];
                abort_unless($rules->canReject($item), 422);
                $item = $rules->reject($item, $reason);
            } else {
                abort_unless($rules->canPublish($item), 422);
                $item = $rules->publish($item);
            }

            $item->user->notify(new ListingStatusNotification($item, $item->status->value, $reason));
            DB::table('bale_mini_reviews')->insert([
                'listing_id' => $item->id,
                'admin_id' => $request->user()->id,
                'action' => $action,
                'reason' => $reason,
                'created_at' => now(),
            ]);
        }, 3);

        unset($filters['listing']);
        $next = $this->pending($filters)->where('id', '>', $listing)->oldest('id')->value('id');
        if ($next !== null) {
            $filters['listing'] = $next;
        }

        return redirect()->route('admin.bale.mini.queue', $filters)->with('status', $action === 'reject' ? 'آگهی رد شد.' : 'آگهی تأیید شد.');
    }

    private function filters(Request $request): array
    {
        return array_filter($request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'device' => ['nullable', 'string', 'max:40'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'listing' => ['nullable', 'integer', 'min:1'],
        ]), fn ($value) => $value !== null && $value !== '');
    }

    private function pending(array $filters): Builder
    {
        $query = Listing::query()->where('status', ListingStatus::Pending)
            ->when($filters['q'] ?? null, fn (Builder $query, $search) => $query->where('title', 'like', '%'.$search.'%'))
            ->when($filters['device'] ?? null, fn (Builder $query, $device) => $query->whereHas('phoneModel',
                fn (Builder $model) => $model->where('device_type', $device)));

        if (isset($filters['date'])) {
            $day = \Illuminate\Support\Carbon::parse($filters['date'], 'Asia/Tehran')->startOfDay();
            $query->where('created_at', '>=', $day->copy()->setTimezone(config('app.timezone')))
                ->where('created_at', '<', $day->addDay()->setTimezone(config('app.timezone')));
        }

        return $query;
    }

    private function authorizeConnection(Request $request, BaleBot $bot, bool $lock = false): void
    {
        abort_unless($bot->enabled(), 404);
        $user = $lock ? $request->user()->newQuery()->lockForUpdate()->find($request->user()->id) : $request->user();
        $sender = $bot->senderForAdmin($user);
        abort_unless($sender !== null && DB::table('bale_admin_connections')
            ->where('user_id', $user->id)
            ->where('bale_user_id', $sender)
            ->whereNotNull('verified_at')
            ->exists(), 403);
    }
}
