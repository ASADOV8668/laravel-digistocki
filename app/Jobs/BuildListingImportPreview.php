<?php

namespace App\Jobs;

use App\Models\ListingImportRun;
use App\Services\ListingImport\ListingImportParserRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class BuildListingImportPreview implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 180;

    public function __construct(public int $runId) {}

    public function handle(ListingImportParserRegistry $registry): void
    {
        $run = ListingImportRun::query()->with(['parser', 'seller.storefront'])->find($this->runId);
        if (! $run || $run->status !== 'queued' || ! $run->parser || ! $run->seller) {
            return;
        }

        try {
            $unit = $run->seller->storefront?->listing_import_price_unit;
            $result = $registry->make($run->parser, $unit)->parse($run->original_text, $run->result_rows['date'] ?? today('Asia/Tehran')->toDateString());
            $rows = $result['items'];
            if ($rows === [] || count($rows) > (int) config('listing_import.max_detected_rows', 250)) {
                throw new \RuntimeException('parsed_row_limit_or_empty');
            }
            $run->update(['status' => 'ready', 'parsed_rows' => $rows, 'detected_count' => count($rows)]);
        } catch (Throwable $exception) {
            report($exception);
            $run->update(['status' => 'failed', 'failure_type' => 'preview_processing_failed', 'completed_at' => now()]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        ListingImportRun::query()->whereKey($this->runId)->where('status', 'queued')->update([
            'status' => 'failed',
            'failure_type' => 'preview_job_failed',
            'completed_at' => now(),
        ]);
        if ($exception) {
            report($exception);
        }
    }
}
