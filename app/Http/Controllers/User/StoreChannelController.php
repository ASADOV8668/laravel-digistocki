<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\SellerStore;
use App\Models\StoreChannel;
use App\Models\StoreChannelPost;
use App\Models\StoreChannelView;
use App\Models\User;
use App\Notifications\StoreChannelPostPublished;
use App\Services\ImageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StoreChannelController extends Controller
{
    public function index(Request $request): View
    {
        $this->ensureEnabled();
        $term = $this->normalize((string) $request->query('q'));
        $channels = StoreChannel::query()->discoverable()->with(['storefront.user', 'storefront.city', 'storefront.province'])
            ->withCount('members')
            ->when($request->user(), fn (Builder $query) => $query->withExists(['members as is_member' => fn (Builder $members) => $members->where('user_id', $request->user()->id)]))
            ->when($term !== '', function (Builder $query) use ($term): void {
                $query->where(function (Builder $search) use ($term): void {
                    $like = '%'.$term.'%';
                    $search->where('name', 'like', $like)->orWhere('slug', 'like', $like)
                        ->orWhereHas('storefront', fn (Builder $store) => $store->where('name', 'like', $like)
                            ->orWhereHas('city', fn (Builder $city) => $city->where('name', 'like', $like))
                            ->orWhereHas('user.listings', fn (Builder $listing) => $listing->published()->where('title', 'like', $like)));
                });
            })
            ->latest('id')->paginate((int) config('store_channels.discover_per_page', 18))->withQueryString();

        return view('channels.index', compact('channels', 'term'));
    }

    public function show(Request $request, StoreChannel $channel): View
    {
        $this->ensureEnabled();
        $this->authorize('view', $channel);
        $channel->load(['storefront.user', 'storefront.city', 'storefront.province', 'group']);
        $channel->group?->loadCount('memberships');
        $this->recordDailyView($request, $channel);
        $posts = $channel->posts()->whereNotNull('published_at')->with(['author', 'products.listing.primaryImage'])
            ->orderByDesc('is_pinned')->latest('published_at')
            ->paginate((int) config('store_channels.posts_per_page', 20));
        $membership = auth()->user()?->storeChannels()->whereKey($channel->id)->first();

        if ($membership) {
            $membership->pivot->last_read_at = now();
            $membership->pivot->save();
        }

        return view('channels.show', compact('channel', 'posts', 'membership'));
    }

    public function showInvite(string $inviteCode): View
    {
        $this->ensureEnabled();
        $channel = StoreChannel::query()->where('invite_code', $inviteCode)->where('is_active', true)
            ->where('is_public', false)->whereHas('storefront', fn (Builder $store) => $store
            ->where('approval_status', 'approved')->where('is_enabled', true)->where('is_admin_disabled', false))->firstOrFail();

        return view('channels.invite', compact('channel', 'inviteCode'));
    }

    public function joinByInvite(Request $request, string $inviteCode): RedirectResponse
    {
        $this->ensureEnabled();
        $channel = StoreChannel::query()->where('invite_code', $inviteCode)->where('is_active', true)
            ->where('is_public', false)->whereHas('storefront', fn (Builder $store) => $store
            ->where('approval_status', 'approved')->where('is_enabled', true)->where('is_admin_disabled', false))->firstOrFail();
        $channel->memberships()->firstOrCreate(['user_id' => $request->user()->id]);

        return redirect()->route('channels.show', $channel->slug)->with('status', 'عضویت در کانال خصوصی انجام شد.');
    }

    public function join(Request $request, StoreChannel $channel): RedirectResponse
    {
        $this->ensureEnabled();
        abort_unless($channel->is_active && $channel->storefront?->isPubliclyEnabled(), 404);
        abort_unless($channel->is_public, 404);
        $channel->memberships()->firstOrCreate(['user_id' => $request->user()->id]);

        return back()->with('status', 'عضویت در کانال انجام شد.');
    }

    public function leave(Request $request, StoreChannel $channel): RedirectResponse
    {
        $this->ensureEnabled();
        $channel->memberships()->where('user_id', $request->user()->id)->delete();

        return back()->with('status', 'از کانال خارج شدید.');
    }

    public function mute(Request $request, StoreChannel $channel): RedirectResponse
    {
        $this->ensureEnabled();
        $membership = $channel->memberships()->where('user_id', $request->user()->id)->firstOrFail();
        $membership->update(['notifications_muted' => ! $membership->notifications_muted]);

        return back()->with('status', $membership->notifications_muted ? 'اعلان کانال بی‌صدا شد.' : 'اعلان کانال فعال شد.');
    }

    public function manage(Request $request): View
    {
        $this->ensureEnabled();
        [$store, $channel] = $this->managementScope($request);
        $isChannelOwner = (int) $store->user_id === (int) $request->user()->id;
        $channel?->loadCount(['members', 'views']);
        $channel?->load([
            'group.memberships.user',
            'posts' => fn ($query) => $query->with('products.listing')->latest('published_at')->limit(20),
        ]);
        $viewsToday = $channel?->views()->whereDate('viewed_on', today())->count() ?? 0;
        $viewsLast7Days = $channel?->views()->whereBetween('viewed_on', [today()->subDays(6), today()])
            ->selectRaw('viewed_on, COUNT(*) AS total')->groupBy('viewed_on')->orderBy('viewed_on')->get() ?? collect();
        $listings = $store->user->listings()->published()->with(['brand', 'phoneModel', 'primaryImage'])
            ->latest('published_at')->limit(200)->get();

        return view('channels.manage', compact('store', 'channel', 'listings', 'isChannelOwner', 'viewsToday', 'viewsLast7Days'));
    }

    public function saveChannel(Request $request, ImageService $images): RedirectResponse
    {
        $this->ensureEnabled();
        $store = $this->approvedStore($request);
        $channel = $store->channel;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'min:3', 'max:80', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::unique('store_channels', 'slug')->ignore($channel?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_public' => ['required', 'boolean'],
            'auto_listing_updates' => ['required', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('store_channels.image_max_kb', 5120)],
        ], ['slug.regex' => 'شناسه کانال فقط می‌تواند شامل حروف انگلیسی کوچک، عدد، خط تیره و زیرخط باشد.']);

        $oldPath = $channel?->image_path;
        $path = $oldPath;
        if ($request->hasFile('image')) {
            $path = $images->store($request->file('image'), 'store-channels/'.$store->id, false)['path'];
        }
        $channel = DB::transaction(fn () => $store->channel()->updateOrCreate([], [
            'slug' => strtolower($data['slug']), 'name' => $data['name'],
            'description' => $data['description'] ?? null, 'is_public' => (bool) $data['is_public'],
            'is_active' => true, 'image_path' => $path,
            'auto_listing_updates' => (bool) $data['auto_listing_updates'],
            'invite_code' => ! (bool) $data['is_public'] ? ($channel?->invite_code ?: bin2hex(random_bytes(24))) : null,
        ]));
        if ($path !== $oldPath && filled($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        return redirect()->route('channels.manage')->with('status', 'تنظیمات کانال ذخیره شد.');
    }

    public function publishPost(Request $request, ImageService $images): RedirectResponse
    {
        $this->ensureEnabled();
        [$store, $channel] = $this->managementScope($request);
        abort_unless($channel && $channel->is_active, 404);
        $this->authorize('manage', $channel);
        $data = $request->validate([
            'type' => ['required', Rule::in(['text', 'product_list', 'stock', 'price_change', 'discount'])],
            'body' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('store_channels.image_max_kb', 5120)],
            'listing_ids' => ['nullable', 'array', 'max:50'],
            'listing_ids.*' => ['required', 'integer', 'distinct', 'exists:listings,id'],
        ]);
        $ids = collect($data['listing_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        $listings = $store->user->listings()->published()->whereIn('id', $ids)->with(['brand', 'phoneModel'])->get();
        abort_if($ids->count() !== $listings->count(), 422, 'فقط آگهی‌های فعال همین فروشگاه را می‌توان به کانال پیوست کرد.');
        abort_if(trim((string) ($data['body'] ?? '')) === '' && $listings->isEmpty() && ! $request->hasFile('image'), 422, 'متن، تصویر یا آگهی برای انتشار انتخاب کنید.');
        abort_if($data['type'] === 'product_list' && $listings->isEmpty(), 422, 'برای لیست قیمت حداقل یک آگهی انتخاب کنید.');

        $imagePath = $request->hasFile('image')
            ? $images->store($request->file('image'), 'store-channel-posts/'.$channel->id, false)['path']
            : null;
        $post = DB::transaction(function () use ($channel, $request, $data, $listings, $imagePath): StoreChannelPost {
            $post = $channel->posts()->create([
                'author_id' => $request->user()->id, 'type' => $data['type'],
                'body' => trim((string) ($data['body'] ?? '')) ?: null, 'image_path' => $imagePath,
                'published_at' => now(),
            ]);
            foreach ($listings as $listing) {
                $post->products()->create([
                    'listing_id' => $listing->id, 'listing_title' => $listing->title,
                    'price_at_publish' => $listing->price, 'price_on_request_at_publish' => $listing->price_on_request,
                    'availability_at_publish' => $listing->status->value,
                ]);
            }

            return $post;
        });

        $post->load('channel');
        $channel->memberships()->where('notifications_muted', false)->where('user_id', '!=', $request->user()->id)
            ->with('user')->get()->each(fn ($membership) => $membership->user?->notify(new StoreChannelPostPublished($post)));

        return redirect()->route('channels.manage')->with('status', 'پست در کانال منتشر شد.');
    }

    public function updatePost(Request $request, StoreChannel $channel, StoreChannelPost $post): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorize('manage', $channel);
        abort_unless($post->store_channel_id === $channel->id, 404);
        $data = $request->validate(['body' => ['nullable', 'string', 'max:5000']]);
        $post->update(['body' => trim((string) ($data['body'] ?? '')) ?: null]);

        return back()->with('status', 'پست ویرایش شد.');
    }

    public function destroyPost(Request $request, StoreChannel $channel, StoreChannelPost $post): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorize('manage', $channel);
        abort_unless($post->store_channel_id === $channel->id, 404);
        $post->delete();

        return back()->with('status', 'پست حذف شد.');
    }

    public function togglePin(Request $request, StoreChannel $channel, StoreChannelPost $post): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorize('manage', $channel);
        abort_unless($post->store_channel_id === $channel->id, 404);
        $post->update(['is_pinned' => ! $post->is_pinned]);

        return back()->with('status', $post->is_pinned ? 'پست سنجاق شد.' : 'سنجاق پست برداشته شد.');
    }

    public function addManager(Request $request): RedirectResponse
    {
        $this->ensureEnabled();
        [$store, $channel] = $this->managementScope($request);
        abort_unless((int) $store->user_id === (int) $request->user()->id, 403);
        abort_unless($channel, 404);
        $data = $request->validate(['manager_identifier' => ['required', 'string', 'max:120']]);
        $needle = trim($data['manager_identifier']);
        $manager = User::query()->where('is_active', true)
            ->where(fn (Builder $query) => $query->where('username', $needle)->orWhere('mobile', $needle))->first();
        abort_if(! $manager || $manager->id === $store->user_id, 422, 'کاربر فعال با این نام کاربری یا شماره پیدا نشد.');
        $channel->managers()->syncWithoutDetaching([$manager->id]);
        $channel->group()->where('is_active', true)->first()?->memberships()->firstOrCreate(['user_id' => $manager->id]);

        return back()->with('status', 'مدیر کانال اضافه شد.');
    }

    public function removeManager(Request $request, StoreChannel $channel, User $manager): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorize('manage', $channel);
        abort_unless((int) $channel->storefront?->user_id === (int) $request->user()->id, 403);
        $channel->managers()->detach($manager->id);

        return back()->with('status', 'دسترسی مدیر کانال برداشته شد.');
    }

    private function approvedStore(Request $request): SellerStore
    {
        $store = $request->user()->storefront;
        abort_unless($store instanceof SellerStore && $store->isPubliclyEnabled(), 403, 'مدیریت کانال فقط برای فروشگاه تأییدشده و فعال مجاز است.');

        return $store;
    }

    /** @return array{SellerStore, StoreChannel|null} */
    private function managementScope(Request $request): array
    {
        $store = $request->user()->storefront;
        if ($store instanceof SellerStore && $store->isPubliclyEnabled()) {
            return [$store, $store->channel()->withCount('members')->first()];
        }

        $channel = StoreChannel::query()->whereHas('managers', fn (Builder $query) => $query->whereKey($request->user()->id))
            ->whereHas('storefront', fn (Builder $query) => $query->where('approval_status', 'approved')->where('is_enabled', true)->where('is_admin_disabled', false))
            ->with('storefront.user')->withCount('members')->first();
        abort_unless($channel, 403, 'به مدیریت کانال فروشگاهی دسترسی ندارید.');

        return [$channel->storefront, $channel];
    }

    private function ensureEnabled(): void
    {
        abort_unless(config('store_channels.enabled'), 404);
    }

    private function recordDailyView(Request $request, StoreChannel $channel): void
    {
        if ($request->user() && $channel->isManagedBy($request->user())) {
            return;
        }

        $identity = $request->user()
            ? 'user:'.$request->user()->getKey()
            : 'session:'.$request->session()->getId();
        $viewerKey = hash_hmac('sha256', $identity, (string) config('app.key'));

        StoreChannelView::query()->insertOrIgnore([
            'store_channel_id' => $channel->id,
            'viewer_key' => $viewerKey,
            'viewed_on' => today()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function normalize(string $value): string
    {
        return strtr(mb_strtolower(trim($value)), ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', '‌' => ' ', 'ـ' => '']);
    }
}
