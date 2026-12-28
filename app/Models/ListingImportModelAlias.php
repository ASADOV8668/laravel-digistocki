<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingImportModelAlias extends Model
{
    protected $fillable = ['alias', 'normalized_alias', 'phone_model_id', 'is_active', 'created_by', 'approved_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function phoneModel(): BelongsTo
    {
        return $this->belongsTo(PhoneModel::class);
    }
}
