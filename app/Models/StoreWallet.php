<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class StoreWallet extends Model
{
    protected $fillable = ['seller_store_id', 'balance_toman'];

    protected function casts(): array
    {
        return ['balance_toman' => 'integer'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(SellerStore::class, 'seller_store_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(StoreWalletTransaction::class);
    }
}
