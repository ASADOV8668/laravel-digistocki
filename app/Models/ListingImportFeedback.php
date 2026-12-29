<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingImportFeedback extends Model
{
    protected $fillable = [
        'seller_id', 'actor_id', 'listing_import_run_id', 'phone_model_id',
        'approved_alias_id', 'field_key', 'source_phrase', 'status',
    ];

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function phoneModel(): BelongsTo
    {
        return $this->belongsTo(PhoneModel::class);
    }

    public function approvedAlias(): BelongsTo
    {
        return $this->belongsTo(ListingImportModelAlias::class, 'approved_alias_id');
    }
}
