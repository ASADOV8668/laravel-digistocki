<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SearchAlias extends Model
{
    use HasFactory;

    protected $fillable = ['term', 'replacement', 'language', 'target_type', 'target_id', 'brand_id', 'phone_model_id', 'attribute_id', 'attribute_value', 'is_active', 'priority'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'priority' => 'integer'];
    }

    public function brand(): BelongsTo { return $this->belongsTo(Brand::class); }
    public function phoneModel(): BelongsTo { return $this->belongsTo(PhoneModel::class); }
    public function attribute(): BelongsTo { return $this->belongsTo(Attribute::class); }
}
