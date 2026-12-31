<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var array<string, string> */
    private array $labels = [
        'Coral' => 'مرجانی',
        'Burgundy' => 'زرشکی',
        'Glacier' => 'یخی',
        'Silver' => 'نقره‌ای',
        'Black' => 'مشکی',
        'Sky Blue' => 'آبی آسمانی',
        'Cloud White' => 'سفید ابری',
        'Space Black' => 'مشکی فضایی',
        'Light Gold' => 'طلایی روشن',
        'Lavender' => 'اسطوخودوسی',
        'Mist Blue' => 'آبی مه‌آلود',
        'White' => 'سفید',
        'Sage' => 'سبز مریم‌گلی',
        'Green' => 'سبز',
        'Soft Pink' => 'صورتی ملایم',
        'Ultramarine' => 'لاجوردی',
        'Teal' => 'سبزآبی',
        'Pink' => 'صورتی',
        'Yellow' => 'زرد',
        'Blue' => 'آبی',
        'Midnight' => 'نیمه‌شب',
        'Purple' => 'بنفش',
        'Starlight' => 'نور ستاره',
        'Red' => 'قرمز',
        'Black Titanium' => 'تیتانیوم مشکی',
        'White Titanium' => 'تیتانیوم سفید',
        'Blue Titanium' => 'تیتانیوم آبی',
        'Natural Titanium' => 'تیتانیوم طبیعی',
        'Gold' => 'طلایی',
        'Deep Purple' => 'بنفش تیره',
        'Sierra Blue' => 'آبی سیرا',
        'Alpine' => 'آلپاین',
        'Space Gray' => 'خاکستری فضایی',
        'Midnight Green' => 'سبز نیمه‌شب',
        'Cosmic Orange' => 'نارنجی کیهانی',
        'Deep Blue' => 'آبی تیره',
        'Desert Titanium' => 'تیتانیوم بیابانی',
        'Star White' => 'سفید ستاره‌ای',
        'Night Sky' => 'آسمان شب',
        'Alpine Green' => 'سبز آلپاین',
        'Graphite' => 'گرافیتی',
        'Pacific Blue' => 'آبی اقیانوسی',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $attribute = DB::table('attributes')->where('slug', 'color')->first(['id', 'options', 'option_labels']);

            if ($attribute === null) {
                return;
            }

            $options = is_array($attribute->options) ? $attribute->options : (json_decode((string) $attribute->options, true) ?: []);
            $savedLabels = is_array($attribute->option_labels) ? $attribute->option_labels : (json_decode((string) $attribute->option_labels, true) ?: []);
            $labels = [];

            foreach (array_map('strval', $options) as $option) {
                $existing = trim((string) ($savedLabels[$option] ?? ''));
                $label = $existing !== '' ? $existing : ($this->labels[$option] ?? null);

                if ($label !== null) {
                    $labels[$option] = $label;
                }
            }

            DB::table('attributes')->where('id', $attribute->id)->update([
                'option_labels' => json_encode($labels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        });
    }

    public function down(): void
    {
        // Keep the labels on rollback so an administrator's later edits are not erased.
    }
};
