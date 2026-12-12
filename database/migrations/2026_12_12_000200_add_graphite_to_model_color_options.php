<?php

use App\Models\Attribute;
use App\Models\AttributeOptionRestriction;
use App\Models\ModelAttribute;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $attribute = Attribute::query()->where('slug', 'color')->first();
        if (! $attribute) {
            return;
        }

        ModelAttribute::query()
            ->where('attribute_id', $attribute->id)
            ->whereNotNull('custom_options')
            ->get()
            ->each(function (ModelAttribute $modelAttribute): void {
                $options = array_values(array_unique([...($modelAttribute->custom_options ?? []), 'گرافیت']));
                $modelAttribute->forceFill(['custom_options' => $options])->save();
            });

        AttributeOptionRestriction::query()
            ->where('attribute_id', $attribute->id)
            ->get()
            ->each(function (AttributeOptionRestriction $restriction): void {
                $options = array_values(array_unique([...($restriction->options ?? []), 'گرافیت']));
                $restriction->forceFill(['options' => $options])->save();
            });
    }

    public function down(): void
    {
        $attribute = Attribute::query()->where('slug', 'color')->first();
        if (! $attribute) {
            return;
        }

        ModelAttribute::query()
            ->where('attribute_id', $attribute->id)
            ->whereNotNull('custom_options')
            ->get()
            ->each(function (ModelAttribute $modelAttribute): void {
                $modelAttribute->forceFill(['custom_options' => array_values(array_filter($modelAttribute->custom_options ?? [], fn (mixed $option): bool => $option !== 'گرافیت'))])->save();
            });

        AttributeOptionRestriction::query()
            ->where('attribute_id', $attribute->id)
            ->get()
            ->each(function (AttributeOptionRestriction $restriction): void {
                $restriction->forceFill(['options' => array_values(array_filter($restriction->options ?? [], fn (mixed $option): bool => $option !== 'گرافیت'))])->save();
            });
    }
};
