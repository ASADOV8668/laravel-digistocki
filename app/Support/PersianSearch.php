<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

final class PersianSearch
{
    public static function catalogLikes(string $term): array
    {
        $aliases = [
            'ده' => '10', 'یازده' => '11', 'دوازده' => '12', 'سیزده' => '13', 'چهارده' => '14',
            'پانزده' => '15', 'شانزده' => '16', 'هفده' => '17', 'هجده' => '18', 'نوزده' => '19',
            'پرو' => 'Pro', 'مکس' => 'Max', 'پلاس' => 'Plus', 'مینی' => 'mini', 'اولترا' => 'Ultra',
        ];
        $words = preg_split('/[\s\x{200C}]+/u', self::normalize($term), -1, PREG_SPLIT_NO_EMPTY);
        $numeric = implode(' ', array_map(fn ($word) => is_numeric($aliases[$word] ?? null) ? $aliases[$word] : $word, $words));
        $english = implode(' ', array_map(fn ($word) => $aliases[$word] ?? $word, $words));
        $compact = str_replace('Pro Plus', 'Pro+', $english);

        return array_values(array_unique([
            ...array_slice(self::likes($english), 0, 48),
            ...array_slice(self::likes($compact), 0, 48),
            ...array_slice(self::likes($term), 0, 96),
            ...array_slice(self::likes($numeric), 0, 48),
            ...array_slice(self::likes(PersianNumber::digits($numeric)), 0, 48),
        ]));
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
        return trim(strtr(PersianDigits::toEnglish($term), [
            'آ' => 'ا', 'ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ۀ' => 'ه', 'ة' => 'ه',
        ]));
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
