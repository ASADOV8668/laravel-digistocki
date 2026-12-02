<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Model;

class StoreWalletTransaction extends Model
{
    protected $fillable = [
        'store_wallet_id', 'reference', 'type', 'amount_toman',
        'balance_before_toman', 'balance_after_toman', 'description',
        'source_type', 'source_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount_toman' => 'integer',
            'balance_before_toman' => 'integer',
            'balance_after_toman' => 'integer',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(StoreWallet::class, 'store_wallet_id');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
