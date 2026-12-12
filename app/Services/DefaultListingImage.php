<?php

namespace App\Services;

use App\Models\Listing;
use Illuminate\Support\Facades\Storage;

class DefaultListingImage
{
    public const SIZE = 640;
    public const MAX_BYTES = 60 * 1024;

    public function path(int $modelId, string $color): string
    {
        return 'device-gallery/'.$modelId.'/'.hash('sha256', $color).'.webp';
    }

    public function url(int $modelId, string $color, ?string $modelSlug = null): ?string
    {
        $path = $this->path($modelId, $color);
        $disk = Storage::disk('public');

        if ($disk->exists($path)) {
            return $disk->url($path).'?v='.$disk->lastModified($path);
        }

        $bundledPath = $this->bundledPath($color, $modelSlug);

        return $bundledPath && ! $disk->exists($path.'.hidden') ? asset($bundledPath) : null;
    }

    public function sourcePath(int $modelId, string $color, ?string $modelSlug = null): ?string
    {
        $path = $this->path($modelId, $color);
        $disk = Storage::disk('public');

        if ($disk->exists($path)) {
            return $disk->path($path);
        }

        $bundledPath = $this->bundledPath($color, $modelSlug);

        if (! $bundledPath && $color !== '') {
            return $this->sourcePath($modelId, '', $modelSlug);
        }

        return $bundledPath && ! $disk->exists($path.'.hidden') && is_file(public_path($bundledPath))
            ? public_path($bundledPath)
            : null;
    }

    public function remove(int $modelId, string $color, ?string $modelSlug): bool
    {
        $path = $this->path($modelId, $color);
        $disk = Storage::disk('public');

        return (! $this->bundledPath($color, $modelSlug) || $disk->put($path.'.hidden', '1'))
            && $disk->delete($path);
    }

    private function bundledPath(string $color, ?string $modelSlug): ?string
    {
        $finish = $modelSlug === 'iphone-x' ? match ($color) {
            'نقره‌ای', 'نقره ای', 'Silver' => 'silver',
            'گرافیت', 'گرافیتی', 'خاکستری', 'خاکستری فضایی', 'Space Gray', 'Space Grey', 'Graphite' => 'space-gray',
            default => null,
        } : null;

        return $finish ? 'images/device-gallery/iphone-x/'.$finish.'.webp' : null;
    }

    public function forListing(Listing $listing): ?string
    {
        if (! $listing->phone_model_id) {
            return null;
        }

        $color = $listing->relationLoaded('attributeValues')
            ? $listing->attributeValues->firstWhere('attribute.slug', 'color')?->value_string
            : $listing->attributeValues()->whereHas('attribute', fn ($attribute) => $attribute->where('slug', 'color'))->value('value_string');

        return $this->forModel($listing->phone_model_id, $listing->phoneModel?->slug, $color);
    }

    public function forModel(int $modelId, ?string $modelSlug, ?string $color): ?string
    {
        return (filled($color) ? $this->url($modelId, $color, $modelSlug) : null)
            ?? $this->url($modelId, '');
    }
}
