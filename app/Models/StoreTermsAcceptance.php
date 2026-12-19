<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreTermsAcceptance extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'store_terms_version_id', 'accepted_at'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(StoreTermsVersion::class, 'store_terms_version_id');
    }
}
