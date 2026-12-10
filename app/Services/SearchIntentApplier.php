<?php

namespace App\Services;

use App\Enums\AttributeType;
use App\Models\Attribute;
use App\Search\SearchIntent;
use Illuminate\Database\Eloquent\Builder;

final class SearchIntentApplier
{
    public function apply(Builder $query, SearchIntent $intent): Builder
    {
        if ($intent->modelIds !== []) {
            $query->whereIn('phone_model_id', array_values(array_unique(array_map('intval', $intent->modelIds))));
        }

        foreach ($intent->attributeFilters as $attributeId => $value) {
            $attribute = Attribute::query()
                ->whereKey((int) $attributeId)
                ->where('is_active', true)
                ->where('is_filterable', true)
                ->first();

            if (! $attribute || $value === '') {
                continue;
            }

            $query->whereHas('attributeValues', function (Builder $values) use ($attribute, $value): void {
                $values->where('attribute_id', $attribute->id);

                if ($attribute->type === AttributeType::MultiSelect) {
                    $values->whereJsonContains('value_json', $value);
                    return;
                }

                match ($attribute->type) {
                    AttributeType::Integer => $values->where('value_integer', (int) $value),
                    AttributeType::Decimal => $values->where('value_decimal', (float) $value),
                    AttributeType::Boolean => $values->where('value_boolean', filter_var($value, FILTER_VALIDATE_BOOLEAN)),
                    default => $values->where(function (Builder $stored) use ($value): void {
                        $stored->where('value_string', $value);
                        if (is_numeric($value)) {
                            $stored->orWhere('value_integer', (int) $value)
                                ->orWhere('value_decimal', (float) $value);
                        }
                    }),
                };
            });
        }

        return $query;
    }
}
