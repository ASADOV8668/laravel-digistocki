<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BrandListingWizardStep extends \Illuminate\Database\Eloquent\Model
{
    use HasFactory;

    protected $fillable = ['brand_id', 'step_type', 'attribute_id', 'display_type', 'is_required', 'is_active', 'is_independent', 'parent_step_id', 'next_action', 'sort_order', 'priority'];

    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'is_active' => 'boolean', 'is_independent' => 'boolean', 'sort_order' => 'integer', 'priority' => 'integer'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_step_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_step_id');
    }

    public function outgoingConstraints(): HasMany
    {
        return $this->hasMany(SearchStepConstraint::class, 'source_step_id');
    }

    public function incomingConstraints(): HasMany
    {
        return $this->hasMany(SearchStepConstraint::class, 'target_step_id');
    }
}
