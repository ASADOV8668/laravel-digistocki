<?php

namespace App\Console\Commands;

use App\Models\StoreTermsVersion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PublishStoreTerms extends Command
{
    protected $signature = 'store-terms:publish-updated {--publish : Publish the updated terms}';

    protected $description = 'Publish the reviewed store terms as a new version';

    public function handle(): int
    {
        if (! $this->option('publish')) {
            $this->error('Pass --publish to publish the updated terms.');
            return self::FAILURE;
        }

        $body = trim(file_get_contents(resource_path('terms/store-terms-updated.txt')));

        return DB::transaction(function () use ($body): int {
            $latest = StoreTermsVersion::query()->orderByDesc('version')->lockForUpdate()->first();
            if (StoreTermsVersion::current()?->body === $body) {
                $this->info('These terms are already published.');
                return self::SUCCESS;
            }
            if (StoreTermsVersion::query()->whereNull('published_at')->exists()) {
                $this->error('An unpublished draft exists. Review it in the admin panel first.');
                return self::FAILURE;
            }
            StoreTermsVersion::create([
                'version' => ($latest?->version ?? 0) + 1,
                'title' => 'شرایط و قوانین فروشگاه‌های دیجی‌استوکی',
                'body' => $body,
                'reaccept_required' => false,
                'published_at' => now(),
            ]);
            $this->info('Updated store terms published.');
            return self::SUCCESS;
        });
    }
}
