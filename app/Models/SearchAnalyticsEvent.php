<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SearchAnalyticsEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'search_id', 'event_name', 'query', 'normalized_query', 'result_count', 'listing_id',
        'brand_id', 'phone_model_id', 'matched_alias_id', 'matched_synonym_id', 'province_id', 'city_id', 'visitor_hash', 'device_type', 'metadata', 'created_at',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'created_at' => 'datetime', 'result_count' => 'integer'];
    }
}
