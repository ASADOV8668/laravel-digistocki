<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

final class PersianSearch
{
    public static function catalogLikes(string $term): array
    {
        $aliases = self::catalogAliases();
        $normalized = self::normalize($term);
        $corrected = self::correct($normalized);
        $compactNormalized = self::compact($corrected);
        $words = preg_split('/[\s]+/u', $corrected, -1, PREG_SPLIT_NO_EMPTY);
        $numeric = implode(' ', array_map(fn ($word) => is_numeric($aliases[$word] ?? null) ? $aliases[$word] : $word, $words));
        $english = implode(' ', array_map(fn ($word) => $aliases[$word] ?? $word, $words));
        $compact = str_replace('Pro Plus', 'Pro+', $english);
        $compactEnglish = self::compact($english);
        $aliasEnglish = $aliases[$compactNormalized] ?? null;

        return array_values(array_unique([
            ...array_slice(self::likes($english), 0, 48),
            ...array_slice(self::likes($compact), 0, 48),
            ...array_slice(self::likes($compactEnglish), 0, 48),
            ...($aliasEnglish ? self::likes($aliasEnglish) : []),
            ...array_slice(self::likes($corrected), 0, 48),
            ...array_slice(self::likes($term), 0, 96),
            ...array_slice(self::likes($numeric), 0, 48),
            ...array_slice(self::likes(PersianNumber::digits($numeric)), 0, 48),
        ]));
    }

    public static function correction(string $term): ?string
    {
        $normalized = self::normalize($term);
        $corrected = self::correct($normalized);

        return $corrected !== $normalized ? $corrected : null;
    }

    public static function compact(string $term): string
    {
        return preg_replace('/[\s\-_]+/u', '', self::normalize($term)) ?: self::normalize($term);
    }

    public static function canonicalCatalogTerm(string $term): string
    {
        $normalized = self::normalize($term);
        $aliases = self::catalogAliases() + ['پرومکس' => 'Pro Max'];
        $tokens = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return self::normalize(implode(' ', array_map(fn (string $token): string => (string) ($aliases[$token] ?? $token), $tokens)));
    }

    public static function compactLike(string $like): string
    {
        return str_replace([' ', '-', '_', "\u{200C}", "\u{200D}"], '', $like);
    }

    /** @return array<int, string> */
    public static function attributeContextTerms(string $name, string $slug): array
    {
        $name = self::canonicalCatalogTerm($name);
        $slug = self::canonicalCatalogTerm(str_replace('_', ' ', $slug));
        $nameWords = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $slugWords = preg_split('/\s+/u', $slug, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter([$name, $slug, end($nameWords) ?: null, $slugWords[0] ?? null])));
    }

    public static function hasAttributeContext(string $form, string $name, string $slug): bool
    {
        $form = self::canonicalCatalogTerm($form);
        foreach (self::attributeContextTerms($name, $slug) as $term) {
            if (preg_match('/(?:^|\s)'.preg_quote($term, '/').'(?=\s|$)/u', $form)) {
                return true;
            }
        }

        return false;
    }

    private static function correct(string $term): string
    {
        $typos = [
            'iphon' => 'iphone',
            'iphne' => 'iphone',
            'ipone' => 'iphone',
            'samsong' => 'samsung',
            'samsun' => 'samsung',
            'سامسونگگ' => 'سامسونگ',
        ];

        return collect(preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY))
            ->map(function (string $word) use ($typos): string {
                if (isset($typos[$word])) {
                    return $typos[$word];
                }

                foreach ($typos as $wrong => $right) {
                    if (! str_starts_with($word, $right)
                        && str_starts_with($word, $wrong)
                        && preg_match('/\d+$/u', substr($word, strlen($wrong)))) {
                        return $right.substr($word, strlen($wrong));
                    }
                }

                return $word;
            })
            ->implode(' ');
    }

    /** @return array<string, string> */
    private static function catalogAliases(): array
    {
        return [
            'ده' => '10', 'یازده' => '11', 'دوازده' => '12', 'سیزده' => '13', 'چهارده' => '14',
            'پانزده' => '15', 'شانزده' => '16', 'هفده' => '17', 'هیفده' => '17',
            'هجده' => '18', 'هیجده' => '18', 'نوزده' => '19',
            'پرو' => 'Pro', 'مکس' => 'Max', 'پلاس' => 'Plus', 'مینی' => 'mini', 'اولترا' => 'Ultra',
            'ایفون' => 'iPhone', 'اپل' => 'Apple', 'سامسونگ' => 'Samsung', 'شیائومی' => 'Xiaomi',
            'هواوی' => 'Huawei', 'نوکیا' => 'Nokia', 'سونی' => 'Sony', 'گوگل' => 'Google',
            'وانپلاس' => 'OnePlus', 'اوپو' => 'Oppo', 'ویوو' => 'Vivo', 'ریلمی' => 'Realme',
            'ایسوس' => 'Asus', 'موتورولا' => 'Motorola',
            'حافظهداخلی' => 'storage', 'سلامتباتری' => 'battery_health',
            'وضعیتریجستری' => 'registration_status', 'پارتنامبر' => 'part_number',
        ];
    }

    public static function filterCatalog(Builder $query, string $term, array $columns): Builder
    {
        $likes = self::catalogLikes($term) ?: ['%'.trim($term).'%'];

        return $query->where(function (Builder $search) use ($columns, $likes): void {
            foreach ($columns as $column) {
                foreach ($likes as $like) {
                    $search->orWhere($column, 'like', $like);
                }
            }
        });
    }

    /** @return array<int, string> */
    public static function likes(string $term): array
    {
        $term = trim($term);
        $normalized = self::normalize($term);
        if (mb_strlen($normalized) < 2) {
            return [];
        }

        return collect(array_merge(self::variants($term), self::variants($normalized)))
            ->map(fn (string $variant): string => trim($variant))
            ->filter(fn (string $variant): bool => mb_strlen($variant) >= 2)
            ->unique()
            ->map(fn (string $variant): string => '%'.$variant.'%')
            ->values()
            ->all();
    }

    public static function normalize(string $term): string
    {
        $term = PersianDigits::toEnglish($term);
        $term = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $term) ?: $term;
        $term = strtr($term, [
            'آ' => 'ا', 'أ' => 'ا', 'إ' => 'ا', 'ٱ' => 'ا',
            'ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ۀ' => 'ه', 'ة' => 'ه',
            'ؤ' => 'و', 'ئ' => 'ی', 'ـ' => '',
            "\u{200C}" => ' ', "\u{200D}" => ' ',
        ]);
        $term = preg_replace('/\s+/u', ' ', $term) ?: $term;

        return mb_strtolower(trim($term), 'UTF-8');
    }

    /** @return array<int, string> */
    private static function variants(string $term): array
    {
        $choices = [
            'ا' => ['ا', 'آ'], 'آ' => ['ا', 'آ'],
            'گ' => ['گ', 'ک', 'ك'], 'ک' => ['ک', 'گ', 'ك'], 'ك' => ['ک', 'گ', 'ك'],
            'ی' => ['ی', 'ي', 'ى'], 'ي' => ['ی', 'ي', 'ى'], 'ى' => ['ی', 'ي', 'ى'],
        ];
        $variants = [''];

        foreach (preg_split('//u', $term, -1, PREG_SPLIT_NO_EMPTY) as $character) {
            $next = [];
            foreach ($variants as $variant) {
                foreach ($choices[$character] ?? [$character] as $choice) {
                    $next[] = $variant.$choice;
                }
            }
            $variants = array_slice(array_values(array_unique($next)), 0, 256);
        }

        return $variants;
    }
}
