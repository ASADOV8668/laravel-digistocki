<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\StoreChannel;
use App\Models\StoreChannelGroupMessage;
use App\Models\User;
use App\Notifications\StoreChannelGroupMessagePublished;
use App\Services\ImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StoreChannelGroupController extends Controller
{
    public function show(Request $request, StoreChannel $channel): View
    {
        $this->ensureEnabled();
        $this->authorize('view', $channel);
        $group = $channel->group()->where('is_active', true)->firstOrFail();
        $membership = $request->user()?->storeChannelGroups()->whereKey($group->id)->first();

        if ($membership && ! $membership->pivot->is_banned) {
            $membership->pivot->last_read_at = now();
            $membership->pivot->save();
        }

        $messages = $group->messages()->with('user')->orderByDesc('is_pinned')->latest('id')->paginate(40);

        return view('channels.group-show', compact('channel', 'group', 'membership', 'messages'));
    }

    public function join(Request $request, StoreChannel $channel): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorize('view', $channel);
        $group = $channel->group()->where('is_active', true)->firstOrFail();
        $existingMembership = $group->memberships()->where('user_id', $request->user()->id)->first();
        abort_if($existingMembership?->is_banned, 403, 'عضویت شما در این گروه مسدود شده است.');

        if ($channel->is_public) {
            $channel->memberships()->firstOrCreate(['user_id' => $request->user()->id]);
        } elseif (! $channel->memberships()->where('user_id', $request->user()->id)->exists() && ! $channel->isManagedBy($request->user())) {
            abort(403);
        }

        $membership = $group->memberships()->firstOrCreate(['user_id' => $request->user()->id]);

        return redirect()->route('channels.groups.show', $channel->slug)->with('status', 'به گروه فروشگاه پیوستید.');
    }

    public function leave(Request $request, StoreChannel $channel): RedirectResponse
    {
        $this->ensureEnabled();
        $group = $channel->group()->where('is_active', true)->firstOrFail();
        $group->memberships()->where('user_id', $request->user()->id)->delete();

        return redirect()->route('channels.show', $channel->slug)->with('status', 'از گروه فروشگاه خارج شدید.');
    }

    public function toggleNotifications(Request $request, StoreChannel $channel): RedirectResponse
    {
        $this->ensureEnabled();
        $group = $channel->group()->where('is_active', true)->firstOrFail();
        $membership = $group->memberships()->where('user_id', $request->user()->id)->firstOrFail();
        abort_if($membership->is_banned, 403);
        $membership->update(['notifications_muted' => ! $membership->notifications_muted]);

        return back()->with('status', $membership->notifications_muted ? 'اعلان گروه بی‌صدا شد.' : 'اعلان گروه فعال شد.');
    }

    public function storeMessage(Request $request, StoreChannel $channel, ImageService $images): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorize('view', $channel);
        $group = $channel->group()->where('is_active', true)->firstOrFail();
        $membership = $group->memberships()->where('user_id', $request->user()->id)->firstOrFail();
        abort_if($membership->is_banned, 403, 'عضویت شما در این گروه مسدود شده است.');
        abort_if($membership->is_restricted, 403, 'امکان ارسال پیام در این گروه موقتاً برای شما غیرفعال است.');
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:3000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('store_channels.image_max_kb', 5120)],
        ]);
        abort_if(trim((string) ($data['body'] ?? '')) === '' && ! $request->hasFile('image'), 422, 'متن یا تصویر پیام را وارد کنید.');

        $imagePath = $request->hasFile('image')
            ? $images->store($request->file('image'), 'store-channel-groups/'.$group->id, false)['path']
            : null;
        $message = DB::transaction(fn (): StoreChannelGroupMessage => $group->messages()->create([
            'user_id' => $request->user()->id,
            'body' => trim((string) ($data['body'] ?? '')) ?: null,
            'image_path' => $imagePath,
        ]));

        $message->load(['group.channel']);
        $group->memberships()->where('notifications_muted', false)->where('is_banned', false)
            ->where('user_id', '!=', $request->user()->id)->with('user')->orderBy('id')->chunk(100, function ($memberships) use ($message): void {
                foreach ($memberships as $membership) {
                    $membership->user?->notify(new StoreChannelGroupMessagePublished($message));
                }
            });

        return redirect()->route('channels.groups.show', $channel->slug)->with('status', 'پیام در گروه ارسال شد.');
    }

    public function destroyMessage(Request $request, StoreChannel $channel, StoreChannelGroupMessage $message): RedirectResponse
    {
        $this->ensureEnabled();
        abort_unless($message->group?->store_channel_id === $channel->id, 404);
        abort_unless($message->user_id === $request->user()->id || $channel->isManagedBy($request->user()), 403);
        $message->delete();

        return back()->with('status', 'پیام حذف شد.');
    }

    public function togglePin(Request $request, StoreChannel $channel, StoreChannelGroupMessage $message): RedirectResponse
    {
        $this->ensureEnabled();
        abort_unless($message->group?->store_channel_id === $channel->id, 404);
        $this->authorize('manage', $channel);
        $message->update(['is_pinned' => ! $message->is_pinned]);

        return back()->with('status', $message->is_pinned ? 'پیام سنجاق شد.' : 'سنجاق پیام برداشته شد.');
    }

    public function moderateMember(Request $request, StoreChannel $channel, User $member): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorize('manage', $channel);
        abort_if((int) $channel->storefront?->user_id === (int) $member->id, 422, 'مالک فروشگاه قابل محدودکردن نیست.');
        $group = $channel->group()->where('is_active', true)->firstOrFail();
        $membership = $group->memberships()->where('user_id', $member->id)->firstOrFail();
        $data = $request->validate([
            'action' => ['required', Rule::in(['restrict', 'unrestrict', 'ban', 'unban'])],
        ]);
        $membership->update(match ($data['action']) {
            'restrict' => ['is_restricted' => true],
            'unrestrict' => ['is_restricted' => false],
            'ban' => ['is_banned' => true],
            'unban' => ['is_banned' => false],
        });

        return back()->with('status', 'دسترسی عضو گروه به‌روزرسانی شد.');
    }

    public function saveSettings(Request $request, StoreChannel $channel, ImageService $images): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorize('manage', $channel);
        $group = $channel->group;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'rules' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['required', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('store_channels.image_max_kb', 5120)],
        ]);
        $oldPath = $group?->image_path;
        $imagePath = $oldPath;
        if ($request->hasFile('image')) {
            $imagePath = $images->store($request->file('image'), 'store-channel-groups/'.$channel->id, false)['path'];
        }
        $group = $channel->group()->updateOrCreate([], [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'rules' => $data['rules'] ?? null,
            'image_path' => $imagePath,
            'is_active' => (bool) $data['is_active'],
        ]);
        if ($group->is_active) {
            $group->memberships()->firstOrCreate(['user_id' => $channel->storefront->user_id]);
            $channel->managers()->pluck('users.id')->each(
                fn (int $managerId) => $group->memberships()->firstOrCreate(['user_id' => $managerId]),
            );
        }
        if ($imagePath !== $oldPath && filled($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        return redirect()->route('channels.manage')->with('status', $group->is_active ? 'گروه فروشگاه فعال شد.' : 'گروه غیرفعال شد و سابقهٔ پیام‌ها حفظ شد.');
    }

    private function ensureEnabled(): void
    {
        abort_unless(config('store_channels.enabled'), 404);
    }
}
