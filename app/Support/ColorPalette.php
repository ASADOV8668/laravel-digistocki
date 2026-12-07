<?php

namespace App\Support;

final class ColorPalette
{
    /** @return array<string, string> */
    public static function all(): array
    {
        return [
            'مشکی' => '#111827',
            'سفید' => '#ffffff',
            'طلایی' => '#d4a72c',
            'نقره‌ای' => '#cbd5e1',
            'آبی' => '#2563eb',
            'سبز' => '#16a34a',
            'بنفش' => '#9333ea',
            'خاکستری' => '#6b7280',
            'قرمز' => '#dc2626',
            'صورتی' => '#ec4899',
            'نارنجی' => '#ea580c',
            'سرمه‌ای' => '#172554',
            'مسی' => '#b45309',
            'تیفانی' => '#14b8a6',
            'کرم' => '#f5e6c8',
            'زرد' => '#eab308',
            'Black' => '#111827', 'Black Titanium' => '#111827', 'Space Black' => '#111827',
            'White' => '#ffffff', 'White Titanium' => '#ffffff', 'Star White' => '#ffffff',
            'Gold' => '#d4a72c', 'Silver' => '#cbd5e1', 'Glacier' => '#cbd5e1',
            'Natural Titanium' => '#94a3b8',
            'Blue' => '#2563eb', 'Deep Blue' => '#2563eb', 'Sierra Blue' => '#2563eb', 'Blue Titanium' => '#2563eb',
            'Green' => '#16a34a',
            'Purple' => '#9333ea', 'Deep Purple' => '#9333ea',
            'Gray' => '#6b7280', 'Grey' => '#6b7280', 'Space Gray' => '#6b7280',
            'Red' => '#dc2626', 'Burgundy' => '#9f1239',
            'Pink' => '#ec4899',
            'Orange' => '#ea580c', 'Cosmic Orange' => '#ea580c',
            'Navy' => '#172554', 'Night Sky' => '#172554',
            'Copper' => '#b45309', 'Cream' => '#f5e6c8', 'Starlight' => '#f5e6c8',
            'Yellow' => '#eab308',
            'Desert Titanium' => '#ea580c', 'Deser Titanium' => '#ea580c',
        ];
    }

    public static function hex(?string $name): string
    {
        $normalized = self::normalize($name);

        foreach (self::all() as $label => $hex) {
            if (self::normalize($label) === $normalized) {
                return $hex;
            }
        }

        return '#94a3b8';
    }

    private static function normalize(?string $value): string
    {
        return preg_replace('/\s+/u', ' ', str_replace(['‌', 'ي', 'ك'], ['', 'ی', 'ک'], mb_strtolower(trim((string) $value)))) ?? '';
    }
}
