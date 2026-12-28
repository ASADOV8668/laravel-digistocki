<?php

namespace App\Services\ListingImport;

use App\Models\Listing;
use App\Models\ListingImportRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ListingImportRollbackService
{
    public function snapshot(Listing $listing): array
    {
        $listing->load(['attributeValues', 'images', 'videos']);
        $state = [
            'updated_at' => $listing->updated_at?->toISOString(),
            'status' => $listing->status->value,
            'is_user_disabled' => (bool) $listing->is_user_disabled,
            'title' => $listing->title,
            'description' => $listing->description,
            'price' => $listing->price,
            'price_on_request' => (bool) $listing->price_on_request,
            'attributes' => $listing->attributeValues->sortBy('attribute_id')->map(fn ($value) => [
                'attribute_id' => (int) $value->attribute_id,
                'value_string' => $value->value_string,
                'value_integer' => $value->value_integer,
                'value_decimal' => $value->value_decimal,
                'value_boolean' => $value->value_boolean,
                'value_json' => $value->value_json,
            ])->values()->all(),
            'images' => $listing->images->map(fn ($item) => ['id' => $item->id, 'media_id' => $item->media_id])->values()->all(),
            'videos' => $listing->videos->map(fn ($item) => ['id' => $item->id, 'media_id' => $item->media_id])->values()->all(),
        ];

        return ['listing_id' => $listing->id, 'state' => $state, 'fingerprint' => hash('sha256', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))];
    }

    public function rollback(ListingImportRun $run, int $actorId): void
    {
        DB::transaction(function () use ($run, $actorId): void {
            $run = ListingImportRun::query()->lockForUpdate()->findOrFail($run->id);
            if ($run->status !== 'completed') {
                throw ValidationException::withMessages(['rollback' => 'فقط ایمپورتی که با موفقیت تکمیل شده قابل بازگشت است.']);
            }

            foreach ((array) $run->changed_listing_snapshots as $snapshot) {
                $listing = Listing::query()->lockForUpdate()->find($snapshot['listing_id'] ?? 0);
                if (! $listing || $listing->updated_at?->toISOString() !== ($snapshot['after']['updated_at'] ?? null)
                    || $listing->price !== ($snapshot['after']['price'] ?? null)
                    || $listing->price_on_request !== (bool) ($snapshot['after']['price_on_request'] ?? false)) {
                    throw ValidationException::withMessages(['rollback' => 'یکی از آگهی‌های به‌روزشده بعداً تغییر کرده است. هیچ تغییری برنگرداندم.']);
                }
            }

            foreach ((array) $run->created_listing_snapshots as $snapshot) {
                $listing = Listing::query()->lockForUpdate()->find($snapshot['listing_id'] ?? 0);
                if (! $listing || $this->snapshot($listing)['fingerprint'] !== ($snapshot['fingerprint'] ?? null)) {
                    throw ValidationException::withMessages(['rollback' => 'یکی از آگهی‌های ایجادشده بعداً تغییر کرده است یا در دسترس نیست. هیچ تغییری برنگرداندم.']);
                }
            }

            foreach ((array) $run->changed_listing_snapshots as $snapshot) {
                Listing::query()->whereKey($snapshot['listing_id'])->firstOrFail()->update([
                    'price' => $snapshot['before']['price'] ?? null,
                    'price_on_request' => (bool) ($snapshot['before']['price_on_request'] ?? false),
                ]);
            }
            foreach ((array) $run->created_listing_snapshots as $snapshot) {
                // Listings use soft deletes. Media and the audit history remain intact.
                Listing::query()->whereKey($snapshot['listing_id'])->firstOrFail()->delete();
            }

            $run->forceFill(['status' => 'rolled_back', 'rolled_back_by' => $actorId, 'rolled_back_at' => now()])->save();
        });
    }
}
