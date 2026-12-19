<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Services\ListingArchiveService;
use App\Services\SystemOptions;
use Illuminate\Console\Command;

class PruneListingArchive extends Command
{
    protected $signature = 'listings:prune-archive';
    protected $description = 'حذف دائمی آگهی‌های بایگانی‌شده پس از پایان مدت نگهداری';

    public function handle(SystemOptions $options, ListingArchiveService $archive): int
    {
        $count = 0;
        $cutoff = now()->subDays($options->listingArchiveDays());
        Listing::onlyTrashed()->where('deleted_at', '<=', $cutoff)
            ->chunkById(100, function ($listings) use ($archive, $cutoff, &$count): void {
                foreach ($listings as $listing) {
                    $archive->purge($listing, $cutoff);
                    $count++;
                }
            });
        $this->info("{$count} آگهی حذف دائمی شد.");

        return self::SUCCESS;
    }
}
