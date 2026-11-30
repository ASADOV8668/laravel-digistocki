<?php

namespace App\Services\Support;

use App\Models\Support\Category;
use App\Models\User;
use Illuminate\Support\Collection;

class CategoryTree
{
    public const MAX_DEPTH = 20;

    public const AUDIENCES = ['both' => 'هر دو', 'user' => 'کاربران عادی', 'seller' => 'فروشندگان'];

    public const ICONS = ['book-open' => 'کتاب', 'user-circle' => 'حساب', 'building-storefront' => 'فروشگاه', 'shield-check' => 'امنیت', 'lifebuoy' => 'پشتیبانی'];

    public function audience(?User $user): string
    {
        return $user?->isSeller() ? 'seller' : 'user';
    }

    public function ordered(?Collection $categories = null, ?string $audience = null): Collection
    {
        $children = ($categories ?? Category::query()->orderBy('position')->orderBy('id')->get())->groupBy('parent_id');
        $result = collect();
        $walk = function (?int $parent, string $prefix, int $depth, array $ancestors) use (&$walk, $children, $audience, $result): void {
            foreach ($children->get($parent ?? '', []) as $category) {
                if ($depth > self::MAX_DEPTH || ($audience !== null && (! $category->active || ! in_array($category->audience, ['both', $audience], true)))) {
                    continue;
                }

                $item = clone $category;
                $item->label = $prefix.$category->title;
                $item->ancestors = $ancestors;
                $result->put($category->id, $item);
                $walk($category->id, $item->label.' / ', $depth + 1, [...$ancestors, $item->id]);
            }
        };
        $walk(null, '', 1, []);

        return $result;
    }
}
