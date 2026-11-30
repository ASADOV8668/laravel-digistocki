<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ListingRejection extends Model
{
    protected $fillable = ['admin_id', 'admin_name', 'note'];

    public function reasons(): BelongsToMany
    {
        return $this->belongsToMany(ListingRejectionReason::class, 'listing_rejection_selections')
            ->withPivot('title')->orderBy('listing_rejection_reason_id');
    }
}
