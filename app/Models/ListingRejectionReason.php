<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ListingRejectionReason extends Model
{
    protected $fillable = ['title', 'position', 'active'];

    public function decisions(): BelongsToMany
    {
        return $this->belongsToMany(ListingRejection::class, 'listing_rejection_selections');
    }
}
