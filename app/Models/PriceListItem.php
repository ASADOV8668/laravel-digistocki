<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceListItem extends Model
{
    protected $fillable = [
        'price_list_id', 'phone_model_id', 'brand_id', 'model_name', 'brand_name', 'color',
        'storage', 'ram', 'battery_health', 'condition', 'price_toman', 'currency',
        'price_unit_confirmed', 'availability', 'description', 'attributes', 'source_text', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price_toman' => 'integer', 'price_unit_confirmed' => 'boolean',
            'availability' => 'boolean', 'battery_health' => 'integer', 'attributes' => 'array',
        ];
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    public function phoneModel(): BelongsTo
    {
        return $this->belongsTo(PhoneModel::class);
    }
}
