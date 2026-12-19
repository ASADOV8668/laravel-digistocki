<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreTermsVersion extends Model
{
    protected $fillable = ['version', 'title', 'body', 'reaccept_required', 'published_at', 'created_by'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'reaccept_required' => 'boolean', 'published_at' => 'datetime'];
    }

    public static function current(): ?self
    {
        return static::query()->whereNotNull('published_at')->orderByDesc('version')->first();
    }

    public static function requiredForExisting(): ?self
    {
        return static::query()->whereNotNull('published_at')->where('reaccept_required', true)->orderByDesc('version')->first();
    }

    public function acceptedBy(int $userId): bool
    {
        return StoreTermsAcceptance::query()->where('user_id', $userId)
            ->whereIn('store_terms_version_id', static::query()->where('version', '>=', $this->version)->select('id'))
            ->exists();
    }
}
