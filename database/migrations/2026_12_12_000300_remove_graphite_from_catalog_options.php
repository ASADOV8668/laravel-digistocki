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

        $remove = static fn (mixed $option): bool => ! in_array((string) $option, ['گرافیت', 'Graphite', 'graphite'], true);
        $attribute->forceFill(['options' => array_values(array_filter($attribute->options ?? [], $remove))])->save();

        ModelAttribute::query()->where('attribute_id', $attribute->id)->whereNotNull('custom_options')->get()->each(
            fn (ModelAttribute $item) => $item->forceFill(['custom_options' => array_values(array_filter($item->custom_options ?? [], $remove))])->save(),
        );
        AttributeOptionRestriction::query()->where('attribute_id', $attribute->id)->get()->each(
            fn (AttributeOptionRestriction $item) => $item->forceFill(['options' => array_values(array_filter($item->options ?? [], $remove))])->save(),
        );
    }

    public function down(): void {}
};
