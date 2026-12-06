<?php

namespace App\Observers;

use App\Enums\ListingStatus;
use App\Jobs\SendBaleListingAlert;
use App\Models\Listing;
use App\Services\BaleBot;
use Illuminate\Support\Facades\DB;

class BalePendingListingObserver
{
    public function created(Listing $listing): void
    {
        $this->queueAlerts($listing);
    }

    public function updated(Listing $listing): void
    {
        if ($listing->wasChanged('status')) {
            $this->queueAlerts($listing);
        }
    }

    private function queueAlerts(Listing $listing): void
    {
        if (! config('services.bale.listing_alerts') || ! app(BaleBot::class)->enabled()
            || $listing->status !== ListingStatus::Pending) {
            return;
        }

        foreach (DB::table('bale_admin_connections')->whereNotNull('verified_at')->whereNotNull('user_id')->pluck('user_id') as $adminId) {
            SendBaleListingAlert::dispatch($listing->id, $adminId)
                ->onConnection('database')->onQueue('bale-alerts')->afterCommit();
        }
    }
}
