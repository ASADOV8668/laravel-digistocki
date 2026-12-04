<?php

namespace Database\Seeders;

use App\Models\Support\Category;
use Illuminate\Database\Seeder;

class SupportCategorySeeder extends Seeder
{
    public function run(): void
    {
        $groups = [
            ['راهنمای فروشندگان', 'seller', 'building-storefront', [
                'ثبت‌نام و ایجاد حساب', 'مدیریت فروشگاه', 'ثبت و مدیریت آگهی', 'مدیریت محصولات کارکرده', 'قوانین فروشندگان',
            ]],
            ['راهنمای کاربران', 'user', 'user-circle', [
                'ثبت‌نام و ورود', 'جست‌وجو و فیلتر محصولات', 'مشاهده مشخصات محصولات', 'ارتباط با فروشندگان', 'ثبت گزارش تخلف', 'علاقه‌مندی‌ها', 'امنیت خرید',
            ]],
            ['قوانین و مقررات', 'both', 'shield-check', [
                'قوانین ثبت آگهی', 'قوانین فروشندگان', 'حریم خصوصی', 'شرایط استفاده از خدمات',
            ]],
        ];

        foreach ($groups as $position => [$title, $audience, $icon, $children]) {
            $parent = Category::firstOrCreate(['title' => $title, 'parent_id' => null], [
                'audience' => $audience, 'icon' => $icon, 'position' => $position, 'active' => true,
            ]);
            foreach ($children as $index => $child) {
                Category::firstOrCreate(['title' => $child, 'parent_id' => $parent->id], [
                    'audience' => $audience, 'position' => $index, 'active' => true,
                ]);
            }
        }
    }
}
