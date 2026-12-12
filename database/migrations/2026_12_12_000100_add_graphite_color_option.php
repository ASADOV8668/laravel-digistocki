<?php

use App\Models\Attribute;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $attribute = Attribute::query()->where('slug', 'color')->first();
        if (! $attribute) {
            return;
        }

        $options = array_values(array_unique([...($attribute->options ?? []), 'گرافیت']));
        $attribute->forceFill(['options' => $options])->save();
    }

    public function down(): void
    {
        $attribute = Attribute::query()->where('slug', 'color')->first();
        if (! $attribute) {
            return;
        }

        $attribute->forceFill(['options' => array_values(array_filter($attribute->options ?? [], fn (mixed $option): bool => $option !== 'گرافیت'))])->save();
    }
};
