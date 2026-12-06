<?php

namespace App\Jobs;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;
use App\Services\BaleBot;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SendBaleListingAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public int $listingId, public int $adminId) {}

    public function handle(BaleBot $bot): void
    {
        if (! config('services.bale.listing_alerts') || ! $bot->enabled()) {
            return;
        }

        $listing = Listing::find($this->listingId);
        $sender = $bot->senderForAdmin(User::find($this->adminId));
        if ($listing?->status !== ListingStatus::Pending || $sender === null) {
            return;
        }

        $connection = DB::table('bale_admin_connections')->where('user_id', $this->adminId)
            ->where('bale_user_id', $sender)
            ->whereNotNull('verified_at')
            ->first();
        if ($connection === null) {
            return;
        }

        $path = route('admin.bale.mini.queue', ['listing' => $listing->id], absolute: false);
        $url = rtrim((string) config('app.url'), '/').$path;
        $text = "آگهی در انتظار بررسی\n".mb_substr($listing->title, 0, 200);
        if (! $bot->send($connection->chat_id, $text, [[['text' => 'بررسی آگهی', 'url' => $url]]])) {
            throw new RuntimeException('Bale rejected the listing alert or could not be reached.');
        }
    }
}
