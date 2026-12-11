<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SearchDictionaryCandidate extends Model
{
    protected $fillable = [
        'term', 'replacement', 'language', 'target_type', 'target_id', 'brand_id', 'phone_model_id',
        'attribute_id', 'attribute_value', 'term_hash', 'replacement_hash', 'target_hash', 'confidence',
        'search_count', 'result_count', 'status', 'first_seen_at', 'last_seen_at', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'integer',
            'search_count' => 'integer',
            'result_count' => 'integer',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function phoneModel(): BelongsTo
    {
        return $this->belongsTo(PhoneModel::class);
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
