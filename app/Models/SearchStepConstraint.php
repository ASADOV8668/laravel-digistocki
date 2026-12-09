<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SearchStepConstraint extends Model
{
    use HasFactory;

    protected $fillable = ['source_step_id', 'target_step_id', 'source_value', 'allowed_values', 'blocked_values', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['allowed_values' => 'array', 'blocked_values' => 'array', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function sourceStep(): BelongsTo { return $this->belongsTo(BrandListingWizardStep::class, 'source_step_id'); }
    public function targetStep(): BelongsTo { return $this->belongsTo(BrandListingWizardStep::class, 'target_step_id'); }
}
