<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ListingArchiveService
{
    public function archive(Listing $listing): void
    {
        $copies = [];
        try {
            DB::transaction(function () use ($listing, &$copies): void {
                foreach ($listing->images()->get() as $image) {
                    if (! $image->media_id) {
                        continue;
                    }
                    // Media belongs to the user and may be removed when the account is deleted.
                    $paths = [];
                    foreach (['path' => $image->displayPath(), 'thumbnail_path' => $image->displayPath(true)] as $key => $source) {
                        if (! $source) {
                            $paths[$key] = null;
                            continue;
                        }
                        $target = 'listing-archive/'.$listing->id.'/'.Str::uuid().'.'.pathinfo($source, PATHINFO_EXTENSION);
                        if (! Storage::disk('public')->copy($source, $target)) {
                            throw new \RuntimeException('انتقال تصویر به بایگانی ناموفق بود.');
                        }
                        $copies[] = $target;
                        $paths[$key] = $target;
                    }
                    $image->update([...$paths, 'media_id' => null]);
                }
                $listing->delete();
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($copies);
            throw $exception;
        }
    }

    public function removeAccount(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->storefront?->update(['is_enabled' => false, 'is_admin_disabled' => true, 'user_id' => null]);
            $user->notifications()->delete();
            $user->delete();
        });
    }

    public function purge(Listing $listing, CarbonInterface $cutoff): void
    {
        $paths = DB::transaction(function () use ($listing, $cutoff): array {
            $record = Listing::onlyTrashed()->where('deleted_at', '<=', $cutoff)->lockForUpdate()->find($listing->id);
            if (! $record) {
                return [];
            }
            $paths = $record->images()->get()->flatMap(fn ($image) => [$image->path, $image->thumbnail_path])->filter()->unique();
            $record->forceDelete();

            return $paths->reject(fn ($path) => ListingImage::query()->where('path', $path)->orWhere('thumbnail_path', $path)->exists())->all();
        });
        Storage::disk('public')->delete($paths);
    }
}
