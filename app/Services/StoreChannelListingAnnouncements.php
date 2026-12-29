<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\StoreChannel;
use App\Models\StoreChannelListingAnnouncement;
use App\Models\StoreChannelPost;
use App\Notifications\StoreChannelPostPublished;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class StoreChannelListingAnnouncements
{
    public function publish(Listing $listing, string $eventType): void
    {
        if (! config('store_channels.enabled') || ! in_array($eventType, ['stock', 'price_change'], true)) {
            return;
        }

        $channel = StoreChannel::query()->where('is_active', true)->where('auto_listing_updates', true)
            ->whereHas('storefront', fn ($query) => $query->where('user_id', $listing->user_id)
                ->where('approval_status', 'approved')->where('is_enabled', true)->where('is_admin_disabled', false))
            ->first();
        if (! $channel || $listing->status !== ListingStatus::Approved || $listing->is_user_disabled) {
            return;
        }

        $key = hash('sha256', implode('|', [
            $channel->id, $listing->id, $eventType, (string) $listing->price,
            (string) (int) $listing->price_on_request, (string) $listing->previous_price,
            $listing->updated_at?->format('U.u') ?? (string) Str::uuid(),
        ]));

        try {
            $post = DB::transaction(function () use ($channel, $listing, $eventType, $key): ?StoreChannelPost {
                $announcement = StoreChannelListingAnnouncement::firstOrCreate(
                    ['dedupe_key' => $key],
                    ['store_channel_id' => $channel->id, 'listing_id' => $listing->id, 'event_type' => $eventType],
                );
                if (! $announcement->wasRecentlyCreated) {
                    return null;
                }

                $post = $channel->posts()->create([
                    'author_id' => $channel->storefront->user_id,
                    'type' => $eventType,
                    'body' => $eventType === 'stock' ? 'موجود شد: '.$listing->title : 'تغییر قیمت: '.$listing->title,
                    'published_at' => now(),
                ]);
                $post->products()->create([
                    'listing_id' => $listing->id,
                    'listing_title' => $listing->title,
                    'price_at_publish' => $listing->price,
                    'price_on_request_at_publish' => (bool) $listing->price_on_request,
                    'availability_at_publish' => $listing->status->value,
                ]);
                $announcement->update(['store_channel_post_id' => $post->id]);

                return $post;
            });

            if ($post) {
                $post->load('channel');
                $channel->memberships()->where('notifications_muted', false)->where('user_id', '!=', $channel->storefront->user_id)
                    ->with('user')->get()->each(fn ($membership) => $membership->user?->notify(new StoreChannelPostPublished($post)));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
