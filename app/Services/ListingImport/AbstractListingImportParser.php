<?php

namespace App\Services\ListingImport;

use App\Enums\AttributeType;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\ListingImportModelAlias;
use App\Models\ListingImportTerm;
use App\Models\PhoneModel;
use App\Support\PersianDigits;
use App\Support\PersianSearch;
use Carbon\Carbon;
use Hekmatinasser\Verta\Verta;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

abstract class AbstractListingImportParser implements ListingImportParser
{
    /** @var array<string, int|null> */
    private array $attributeIds = [];

    /** @var array<string, array<string, mixed>> */
    private array $brandCache = [];

    /** @var array<int, PhoneModel> */
    private array $modelCache = [];

    private array $modelAliasCache = [];

    private ?string $lastModelMatchMethod = null;

    /** @var array<int, array{phone_model_id: int, brand_id: int, name: string, score: int}> */
    private array $lastModelCandidates = [];

    private ?int $lastModelMatchScore = null;

    private ?Collection $terms = null;

    private ?Collection $batteryTerms = null;

    private array $termAttributes = [];

    /** @var array<int, Attribute|null> */
    private array $activationAttributes = [];

    /** @var array<string, Collection> */
    private array $namedTerms = [];

    /** Resolve a configured text alias using the same value as its catalog option. */
    protected function namedTermValue(string $text, string $attributeSlug, bool $heading = false): ?string
    {
        $this->namedTerms[$attributeSlug] ??= ListingImportTerm::query()
            ->whereHas('attribute', fn ($query) => $query->where('is_active', true)
                ->where(fn ($query) => $query->where('slug', $attributeSlug)
                    ->when($attributeSlug === 'activation_status', fn ($query) => $query->orWhere('name', 'like', '%ACT/NOT%'))))
            ->whereNotNull('attribute_value')->get()
            ->filter(fn (ListingImportTerm $term): bool => preg_match('/^[\p{L}\p{M}][\p{L}\p{M}\h\x{200C}_-]*$/u', trim($term->emoji)) === 1)
            ->sortByDesc(fn (ListingImportTerm $term): int => mb_strlen($term->emoji));

        $text = $this->normalizeTermText($text);
        if ($heading) {
            $text = preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $text) ?? $text;
        }
        foreach ($this->namedTerms[$attributeSlug] as $term) {
            $source = trim($this->normalizeTermText($term->emoji));
            if ($heading ? $text === $source : $this->containsTerm($text, $source)) {
                return $term->attribute_value;
            }
        }

        return null;
    }

    protected const COLORS = [
        '💙' => 'آبی', '🩵' => 'آبی', '🔵' => 'آبی', '🟦' => 'آبی', '🔷' => 'آبی', '🔹' => 'آبی',
        '💚' => 'سبز', '🟢' => 'سبز', '🟩' => 'سبز',
        '🩷' => 'صورتی', '🩷️' => 'صورتی', '💗' => 'صورتی',
        '🖤' => 'Graphite', '⚫' => 'مشکی', '⚫️' => 'مشکی',
        '🤍' => 'سفید', '⚪' => 'سفید', '⚪️' => 'سفید',
        '💛' => 'زرد', '🟡' => 'زرد', '💜' => 'بنفش', '🟣' => 'بنفش',
        '🍊' => 'نارنجی', '🟤' => 'قهوه‌ای', '🩶' => 'خاکستری',
        '🍒' => 'قرمز', '🔴' => 'قرمز', '🟥' => 'قرمز', '❤️' => 'قرمز', '❤' => 'قرمز',
    ];

    protected function clean(string $text): string
    {
        return app(ImportTextNormalizer::class)->normalize($text);
    }

    /** @return array<int, string> */
    protected function lines(string $text): array
    {
        return array_values(array_filter(array_map(fn (string $line): string => trim($this->clean($line)), explode("\n", $text)), fn (string $line): bool => $line !== ''));
    }

    protected function dateFromText(string $text, ?string $defaultDate): ?string
    {
        if (preg_match('/(?<!\d)(14\d{2})[\/-](\d{1,2})[\/-](\d{1,2})(?!\d)/u', $this->clean($text), $match)) {
            try {
                return Verta::parseFormat('Y/m/d', sprintf('%04d/%02d/%02d', $match[1], $match[2], $match[3]))->datetime()->format('Y-m-d');
            } catch (\Throwable) {
                // The import preview will ask for a date when the source date is invalid.
            }
        }

        if ($defaultDate && Carbon::hasFormat($defaultDate, 'Y-m-d')) {
            return $defaultDate;
        }

        return null;
    }

    /** @return array<string, mixed> */
    protected function row(string $raw, string $modelText, ?string $color, ?int $price, ?int $battery, array $extra = []): array
    {
        $model = $this->resolveModel($modelText);
        $attributes = [];
        $issues = [];
        $termValues = [];
        $colorCandidatesMatched = false;

        if ($model) {
            if ($color !== null && ($id = $this->attributeId('color'))) {
                $attributes[$id] = $color;
            }
            if (($storage = $extra['storage'] ?? $this->storage($modelText)) !== null && ($id = $this->attributeId('storage'))) {
                $attributes[$id] = $storage;
            }
            if ($battery !== null && ($id = $this->attributeId('battery_health'))) {
                $attributes[$id] = $battery;
            }
            if (! empty($extra['part_number']) && ($id = $this->attributeId('part_number'))) {
                $attributes[$id] = $extra['part_number'];
            }
            if (! empty($extra['sim_type']) && ($id = $this->attributeId('sim_type'))) {
                $attributes[$id] = $extra['sim_type'];
            }
            if (isset($extra['registered']) && ($id = $this->attributeId('registered'))) {
                $attributes[$id] = $extra['registered'] ? 1 : 0;
            }
            if (! empty($extra['registration_status']) && ($id = $this->attributeId('registration_status'))) {
                $attributes[$id] = $extra['registration_status'];
            }

            $termText = $raw."\n".$modelText;
            $termValues = $this->termValues($model, $termText);
            if ($battery !== null && ($batteryId = $this->attributeId('battery_health'))) {
                unset($termValues[$batteryId]);
            }
            $attributes = array_replace($attributes, $termValues);
            if ($activation = $extra['activation_status'] ?? null) {
                $this->applyActivationAttribute($attributes, $model->id, $activation);
            }
            if ($id = $this->attributeId('color')) {
                $color = $attributes[$id] ?? $color;
                $candidates = $this->colorCandidates($termText);
                if (! isset($this->termAttributes[$model->id])) {
                    $this->termAttributes[$model->id] = Attribute::query()
                        ->where('is_active', true)
                        ->visibleForModel($model->id)
                        ->with('optionRestrictions')
                        ->whereKey($id)
                        ->get()
                        ->keyBy('id');
                }
                $colorAttribute = ($this->termAttributes[$model->id] ?? null)?->get($id);
                $options = $colorAttribute?->optionsForModel($model->id) ?? [];
                $optionLabels = $colorAttribute?->option_labels ?? [];
                $explicitColor = $extra['explicit_color'] ?? null;
                $explicitColorIsAvailable = $explicitColor !== null && in_array($explicitColor, $options, true);
                $writtenColor = $extra['written_color'] ?? null;
                if (! $explicitColorIsAvailable && $writtenColor !== null && preg_match('/\p{L}/u', $writtenColor)) {
                    $explicitColor = (new CatalogColorMatcher)->match($writtenColor, null, $options, optionLabels: $optionLabels);
                    $explicitColorIsAvailable = $explicitColor !== null;
                }
                if ($explicitColorIsAvailable) {
                    $attributes[$id] = $color = $explicitColor;
                }
                if ($candidates !== [] && $colorAttribute) {
                    $colorCandidatesMatched = true;
                    $detectedColor = $color;
                    $directTermColor = $explicitColorIsAvailable ? $explicitColor : ($termValues[$id] ?? null);
                    // The import terminology is authoritative per project/user
                    // configuration; built-in emoji mapping is only the fallback.
                    $directEmojiColor = $directTermColor ?? $this->emojiColor($termText, $options);
                    $color = $directEmojiColor ?? (new ColorCandidateMatcher)->match($termText, $candidates, $options, $optionLabels);
                    if ($color === null && in_array($detectedColor, ['Graphite', 'مشکی', 'خاکستری'], true)) {
                        $color = (new CatalogColorMatcher)->match($termText, $detectedColor, $options, optionLabels: $optionLabels);
                    }
                }
                if ($color !== null && $colorAttribute) {
                    $color = (new CatalogColorMatcher)->match($termText, $color, $options, optionLabels: $optionLabels);
                }
                if ($color === null) {
                    unset($attributes[$id]);
                } else {
                    $attributes[$id] = $color;
                }
            }
            if ($this->hasHealthyNoDetailsSignal($termText ?? $raw)) {
                foreach (['screen_condition', 'body_condition'] as $slug) {
                    $conditionId = $this->attributeId($slug);
                    if ($conditionId === null) {
                        continue;
                    }
                    $condition = Attribute::query()->whereKey($conditionId)->where('is_active', true)
                        ->visibleForModel($model->id)->with('optionRestrictions')->first();
                    if ($condition && in_array('سالم', $condition->optionsForModel($model->id), true)) {
                        $attributes[$conditionId] = 'سالم';
                    }
                }
            }
        }

        $supported = $model !== null && in_array($this->brandKey($model->brand_id), ['apple', 'samsung', 'xiaomi'], true);
        if (! $model) {
            $issues[] = $this->lastModelCandidates !== []
                ? 'مدل دقیق قطعی نیست؛ پیشنهادهای نزدیک را بررسی کنید یا مدل را دستی انتخاب کنید.'
                : 'مدل گوشی در کاتالوگ پیدا نشد.';
        } elseif (! $supported) {
            $issues[] = 'این محصول فعلاً فقط برای گوشی‌های اپل، سامسونگ و شیائومی قابل وارد کردن است.';
        }
        if ($price === null) {
            $issues[] = 'قیمت از متن تشخیص داده نشد.';
        }
        if ($color === null && $model && $this->attributeId('color')) {
            $issues[] = $colorCandidatesMatched
                ? 'رنگ این ایموجی برای این مدل قطعی نیست؛ لطفاً رنگ را انتخاب کنید.'
                : CatalogColorMatcher::MISSING_COLOR_ISSUE;
        }

        $description = trim((string) ($extra['description'] ?? ''));
        if ($extra['part_number'] ?? null) {
            $description = trim('پارت نامبر: '.$extra['part_number'].' '.$description);
        }
        if ($extra['cycle'] ?? null) {
            $description = trim('Cycle: '.$extra['cycle'].' '.$description);
        }
        if ($extra['activation_status'] ?? null) {
            $description = trim($description.' وضعیت فعال‌سازی: '.($extra['activation_status'] === 'Active' ? 'Active' : 'Not Active'));
        }

        $row = [
            'raw' => trim($raw),
            'supported' => $supported,
            'brand_id' => $model?->brand_id,
            'phone_model_id' => $model?->id,
            'model_match_method' => $this->lastModelMatchMethod,
            'model_match_score' => $this->lastModelMatchScore,
            'model_candidates' => $this->lastModelCandidates,
            'brand_name' => $model?->brand?->name_en ?: $model?->brand?->name,
            'model_name' => $model?->name_en ?: $model?->name,
            'attributes' => $attributes,
            'term_attribute_ids' => array_keys($termValues),
            'color' => $color,
            'color_candidates_matched' => $colorCandidatesMatched,
            'price' => $price,
            'price_on_request' => $price === null,
            'description' => $description,
            'issues' => array_values(array_unique($issues)),
            'unsupported' => ! $supported,
            'part_number' => $extra['part_number'] ?? null,
            'activation_status' => $extra['activation_status'] ?? null,
            'configured_color' => $extra['configured_color'] ?? null,
            'registered' => $extra['registered'] ?? null,
            'cycle' => $extra['cycle'] ?? null,
        ];
        $row['dedupe_key'] = $this->dedupeKey($row);

        return $row;
    }

    private function termValues(PhoneModel $model, string $text): array
    {
        $this->terms ??= ListingImportTerm::query()
            ->where(fn ($query) => $query->whereNotNull('attribute_id')->whereNotNull('attribute_value'))
            ->orWhereNotNull('color_candidates')->orderBy('id')->get()
            ->sortByDesc(fn (ListingImportTerm $term): int => mb_strlen($term->emoji));

        if ($this->terms->isEmpty()) {
            return [];
        }

        $this->termAttributes[$model->id] ??= Attribute::query()->where('is_active', true)
            ->visibleForModel($model->id)->with('optionRestrictions')
            ->where(fn ($query) => $query->where('slug', 'color')
                ->orWhereIn('id', $this->terms->pluck('attribute_id')->filter()->unique()))
            ->get()->keyBy('id');

        $text = $this->normalizeTermText($text);
        $values = [];
        foreach ($this->terms as $term) {
            $attribute = $this->termAttributes[$model->id]->get($term->attribute_id);
            if (! $attribute || ! $this->containsTerm($text, $this->normalizeTermText($term->emoji))
                || ! in_array($term->attribute_value, $attribute->optionsForModel($model->id), true)) {
                continue;
            }

            if ($attribute->type === AttributeType::MultiSelect) {
                if (! in_array($term->attribute_value, $values[$attribute->id] ?? [], true)) {
                    $values[$attribute->id][] = $term->attribute_value;
                }
            } else {
                $values[$attribute->id] ??= $attribute->type === AttributeType::Integer
                    ? (int) $term->attribute_value
                    : $term->attribute_value;
            }
        }

        return $values;
    }

    /** @param array<int, string> $options */
    private function blackEmojiColor(array $options): string
    {
        foreach ($options as $option) {
            if (in_array(mb_strtolower(trim($option)), ['black', 'مشکی', 'سیاه'], true)) {
                return $option;
            }
        }

        return 'Graphite';
    }

    /** @param array<int, string> $options */
    private function emojiColor(string $text, array $options): ?string
    {
        $normalized = str_replace(["\u{FE0E}", "\u{FE0F}"], '', $text);
        if (str_contains($normalized, '🖤')) {
            return $this->blackEmojiColor($options);
        }

        return null;
    }

    private function hasHealthyNoDetailsSignal(string $text): bool
    {
        $normalized = $this->normalizeTermText($text);
        $hasCheck = preg_match('/✅|☑|✔/u', $text) === 1;
        $hasNoDetails = preg_match('/(?:بدون\s+توضیحات|بدون\s+توضیح|no\s+details|no\s+description)/iu', $normalized) === 1;
        $hasContradiction = preg_match('/(?:❌|🚫|شکسته|ضربه\s*خورده|زدگی|خط\s*و\s*خش|معیوب|خراب|تعمیر\s*شده|تعویض\s*شده|damaged|broken|faulty|repaired|replaced)/iu', $normalized) === 1;

        return $hasCheck && $hasNoDetails && ! $hasContradiction;
    }

    private function colorCandidates(string $text): array
    {
        $normalize = fn (string $value): string => str_replace(["\u{FE0E}", "\u{FE0F}"], '', $this->normalizeTermText($value));
        $text = $normalize($text);

        return $this->terms->filter(fn (ListingImportTerm $term): bool => $term->color_candidates
            && $this->containsTerm($text, $normalize($term->emoji)))
            ->flatMap(fn (ListingImportTerm $term): array => $term->color_candidates)->unique()->values()->all();
    }

    private function normalizeTermText(string $text): string
    {
        $text = mb_strtolower(PersianSearch::normalize($this->clean($text)));

        return preg_replace('/[\h\x{200C}]+/u', ' ', $text) ?? $text;
    }

    private function containsTerm(string $text, string $term): bool
    {
        if ($term === '') {
            return false;
        }

        $word = '/[\p{L}\p{N}\p{M}_\x{200C}]/u';
        $startsWithWord = preg_match($word, mb_substr($term, 0, 1));
        $endsWithWord = preg_match($word, mb_substr($term, -1));
        $length = mb_strlen($term);
        $offset = 0;

        while (($start = mb_strpos($text, $term, $offset)) !== false) {
            $end = $start + $length;
            if ((! $startsWithWord || $start === 0 || ! preg_match($word, mb_substr($text, $start - 1, 1)))
                && (! $endsWithWord || ! preg_match($word, mb_substr($text, $end, 1)))) {
                return true;
            }
            $offset = $start + 1;
        }

        return false;
    }

    protected function price(?string $value): ?int
    {
        if (! $value) {
            return null;
        }
        $value = PersianDigits::toEnglish($value);
        $value = str_replace(['٬', '،', ',', '.', '/', ' ', '💰', '💵', 'تومان', 'm', 'M'], '', $value);
        preg_match('/\d+(?:\.\d+)?/', $value, $match);
        if (! isset($match[0])) {
            return null;
        }

        return (int) round(((float) $match[0]) * 1000);
    }

    protected function color(string $value): ?string
    {
        foreach (self::COLORS as $symbol => $label) {
            if (str_contains($value, $symbol)) {
                return $label;
            }
        }

        if (preg_match('/آبی(?:\s+(?:آسمانی|اقیانوسی|کم[\s‌-]*رنگ))?|\b(?:sky|ocean|light)[ -]+blue\b/iu', $value)) {
            return 'آبی';
        }

        $persianColors = [
            'مشکی|سیاه|میدنایت|نیمه\s*شب' => 'مشکی',
            'سفید|استارلایت|نور\s*ستاره' => 'سفید',
            'سبز|سیرا\s*گرین|سبز\s*آبی|سبزآبی|کله\s*غازی' => 'سبز',
            'صورتی|رز|گلبهی' => 'صورتی',
            'بنفش|یاسی|لاوندر' => 'بنفش',
            'زرد' => 'زرد',
            'نارنجی|مرجانی|کورال' => 'نارنجی',
            'قرمز|زرشکی|شرابی|آلبالویی' => 'قرمز',
            'خاکستری|طوسی|گرافیت|گرافیتی|دودی' => 'خاکستری',
            'نقره\s*ای|سیلور' => 'نقره‌ای',
            'طلایی|گلد' => 'طلایی',
            'قهوه\s*ای' => 'قهوه‌ای',
        ];
        foreach ($persianColors as $pattern => $label) {
            if (preg_match('/(?:^|[^\pL])(?:'.$pattern.')(?:$|[^\pL])/iu', $value)) {
                return $label;
            }
        }

        $map = ['blue' => 'آبی', 'black' => 'مشکی', 'white' => 'سفید', 'green' => 'سبز', 'pink' => 'صورتی', 'orange' => 'نارنجی', 'purple' => 'بنفش', 'yellow' => 'زرد', 'red' => 'قرمز', 'gray' => 'خاکستری', 'grey' => 'خاکستری', 'brown' => 'قهوه‌ای', 'graphite' => 'Graphite', 'silver' => 'نقره‌ای', 'burgundy' => 'قرمز', 'coral' => 'نارنجی', 'lavender' => 'بنفش', 'teal' => 'سبز', 'midnight' => 'مشکی', 'starlight' => 'سفید'];
        foreach ($map as $needle => $label) {
            if (preg_match('/(?<!\pL)'.$needle.'(?!\pL)/iu', $value)) {
                return $label;
            }
        }

        return null;
    }

    protected function battery(string $value): ?int
    {
        $value = preg_replace('/باطری/u', 'باتری', $value) ?? $value;
        $value = PersianDigits::toEnglish($value);
        $normalize = static fn (string $text): string => str_replace(["\u{FE0E}", "\u{FE0F}"], '', mb_strtolower($text));
        if ($this->batteryTerms === null) {
            $batteryId = $this->attributeId('battery_health');
            $this->batteryTerms = $batteryId === null ? collect() : ListingImportTerm::query()
                ->where('attribute_id', $batteryId)->orderBy('id')->get(['emoji']);
        }
        $normalized = $normalize($value);
        foreach ($this->batteryTerms as $term) {
            $marker = trim($normalize($term->emoji));
            if ($marker === '') {
                continue;
            }
            $pattern = '/'.preg_quote($marker, '/').'\h*[:=：-]?\h*(\d{1,3})(?![\d.,٬،\/])(?:\h*(?:%|٪|bt))?/iu';
            if (preg_match($pattern, $normalized, $match) && (int) $match[1] <= 100) {
                return (int) $match[1];
            }
            $beforeMarker = '/(?<![\d.,٬،\/])(\d{1,3})\h*(?:%|٪|bt)?\h*'.preg_quote($marker, '/').'/iu';
            if (preg_match($beforeMarker, $normalized, $match) && (int) $match[1] <= 100) {
                return (int) $match[1];
            }
        }
        if (preg_match('/(?:سلامت\h*باتری|باتری|\bbattery(?:\h+health)?\b)\h*[:=：-]?\h*(\d{1,3})(?![\d.,٬،\/])/iu', $normalized, $match)
            && (int) $match[1] <= 100) {
            return (int) $match[1];
        }
        if (preg_match('/🔋\x{FE0F}?\h*[:=：-]?\h*(\d{1,3})(?![\d.,٬،\/])|(?<![\d.,])(\d{1,3})\h*(?:%|٪|bt(?![\pL\pN])|🔋)/iu', $value, $match)) {
            $battery = (int) (($match[1] ?? '') !== '' ? $match[1] : $match[2]);
            if ($battery <= 100 && ($match[1] !== '' || str_contains($match[0], '🔋') || str_contains(mb_strtolower($match[0]), 'bt') || $battery >= 60)) {
                return $battery;
            }
        }

        preg_match_all('/(?<![\d.,])(\d{1,3})\h*[%٪]/u', $value, $percentages);
        foreach ($percentages[1] as $percentage) {
            if ((int) $percentage >= 60 && (int) $percentage <= 100) {
                return (int) $percentage;
            }
        }

        return null;
    }

    protected function storage(string $value): ?int
    {
        if (! preg_match('/(?<!\d)(\d{1,4})\s*(tb|t|g|gb)\b/iu', PersianDigits::toEnglish($value), $match)) {
            return null;
        }

        return in_array(strtolower($match[2]), ['tb', 't'], true) ? (int) $match[1] * 1024 : (int) $match[1];
    }

    /** @return array<int, array<string, mixed>> */
    protected function unique(array $items): array
    {
        $seen = [];
        $result = [];
        foreach ($items as $item) {
            $key = (string) ($item['dedupe_key'] ?? md5(serialize($item)));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $result[] = $item;
        }

        return array_values($result);
    }

    /** @return array{items: array<int, array<string, mixed>>, detected_date: ?string, date_required: bool} */
    protected function result(array $items, string $text, ?string $defaultDate): array
    {
        $date = $this->dateFromText($text, $defaultDate);

        return ['items' => $this->unique($items), 'detected_date' => $date, 'date_required' => $date === null];
    }

    protected function resolveModel(string $text): ?PhoneModel
    {
        $this->lastModelMatchMethod = null;
        $this->lastModelCandidates = [];
        $this->lastModelMatchScore = null;
        $value = Str::lower($this->clean($text));
        $brand = $this->resolveBrand($value);
        if (! $brand) {
            return null;
        }
        $normalized = PersianSearch::normalize($value);
        $this->modelAliasCache[$brand->id] ??= ListingImportModelAlias::query()->where('is_active', true)
            ->whereHas('phoneModel', fn ($query) => $query->where('brand_id', $brand->id)->where('is_active', true))
            ->with('phoneModel')->get();
        foreach ($this->modelAliasCache[$brand->id] as $alias) {
            if ($alias->phoneModel && preg_match('/(?<![\pL\pN])'.preg_quote($alias->normalized_alias, '/').'(?![\pL\pN])/iu', $normalized)) {
                $this->lastModelMatchMethod = 'approved_alias';

                return $alias->phoneModel;
            }
        }
        $models = PhoneModel::query()->where('brand_id', $brand->id)->where('is_active', true)->get();
        $best = null;
        $score = 0;
        foreach ($models as $model) {
            $names = [$model->name, $model->name_en, $model->name_fa, $model->slug];
            foreach (array_filter($names) as $name) {
                $candidate = Str::lower(preg_replace('/[^\pL\pN]+/u', '', PersianDigits::toEnglish((string) $name)) ?? '');
                $haystack = Str::lower(preg_replace('/[^\pL\pN]+/u', '', PersianDigits::toEnglish($value)) ?? '');
                if ($candidate !== '' && $this->containsBoundedModel($haystack, $candidate) && mb_strlen($candidate) > $score) {
                    $best = $model;
                    $score = mb_strlen($candidate);
                }
            }
        }
        if (config('listing_import.smart_mode')) {
            $fuzzy = $this->resolveFuzzyModel($value, $models);
            if ($fuzzy !== null) {
                return $fuzzy;
            }
            if ($this->lastModelCandidates !== []) {
                return null;
            }
        }
        if ($best) {
            $this->lastModelMatchMethod = 'catalog_name';

            return $best;
        }

        $canonical = $this->canonicalIphone($value);
        if ($canonical === 'duo') {
            $matches = $models->filter(fn (PhoneModel $model): bool => $this->canonicalIphone($model->name_en ?: $model->name) === 'duo');

            if ($matches->count() === 1) {
                $this->lastModelMatchMethod = 'canonical_market_name';

                return $matches->first();
            }

            return null;
        }
        if ($canonical) {
            foreach ($models as $model) {
                $modelName = Str::lower(implode(' ', array_filter([$model->name_en, $model->name, $model->name_fa])));
                if ($this->canonicalIphone($modelName) === $canonical) {
                    $this->lastModelMatchMethod = 'canonical_market_name';

                    return $model;
                }
            }
        }

        return null;
    }

    /** @param Collection<int, PhoneModel> $models */
    private function resolveFuzzyModel(string $value, Collection $models): ?PhoneModel
    {
        $ranked = app(ProductModelMatcher::class)->rank($value, $models);
        $suggestionFloor = (int) config('listing_import.model_match.suggestion_score', 70);
        $ranked = array_values(array_filter($ranked, static fn (array $candidate): bool => $candidate['score'] >= $suggestionFloor));
        $this->lastModelCandidates = array_map(static fn (array $candidate): array => [
            'phone_model_id' => $candidate['model']->id,
            'brand_id' => $candidate['model']->brand_id,
            'name' => (string) ($candidate['model']->name_en ?: $candidate['model']->name_fa ?: $candidate['model']->name),
            'score' => $candidate['score'],
        ], $ranked);
        $top = $ranked[0] ?? null;
        $second = $ranked[1] ?? null;
        $minimumScore = (int) config('listing_import.model_match.auto_select_score', 92);
        $minimumMargin = (int) config('listing_import.model_match.minimum_margin', 12);
        if ($top !== null && $top['score'] >= $minimumScore
            && ($second === null || $minimumMargin <= $top['score'] - $second['score'])) {
            $this->lastModelMatchMethod = 'php_fuzzy_high_similarity';
            $this->lastModelMatchScore = $top['score'];
            $this->lastModelCandidates = [];

            return $top['model'];
        }

        return null;
    }

    protected function resolveBrand(string $value): ?Brand
    {
        $key = Str::lower($value);
        if (isset($this->brandCache[$key])) {
            return $this->brandCache[$key]['model'] ?? null;
        }
        $brand = Brand::query()->where('is_active', true)->get()->first(function (Brand $brand) use ($value): bool {
            $english = Str::lower((string) $brand->name_en);
            $name = Str::lower((string) $brand->name);

            return str_contains($value, $english) || str_contains($value, $name)
                || ($english === 'apple' && (str_contains($value, 'iphone') || preg_match('/\b(?:xs|max|se)\b/i', $value)
                    || preg_match('/(?<![\pL\pN])\d{1,2}(?:pm|pmax|promax|pro|p|mini|plus)(?![\pL\pN])/iu', $value)))
                || ($english === 'samsung' && preg_match('/\b(?:s\d{1,2}|a\d{1,2}|galaxy)\b/i', $value))
                || ($english === 'xiaomi' && preg_match('/\b(?:redmi|poco|mi)\b/i', $value));
        });
        $this->brandCache[$key] = ['model' => $brand];

        return $brand;
    }

    private function canonicalIphone(string $value): ?string
    {
        if (preg_match('/\A(?:iphone\s*)?(?:\d{1,2}\s+)?duo\b/i', $value)) {
            return 'duo';
        }
        if (! preg_match('/(?:iphone\s*)?(\d{1,2}|xs\s*max|se(?:\s*2020)?)\s*(pro\s*max|promax|p\s*max|pm|pro|p|plus|mini)?(?![\pL\pN])/iu', $value, $match)) {
            return null;
        }

        $suffix = mb_strtolower(preg_replace('/\s+/u', '', $match[2] ?? '') ?? '');
        $suffix = match ($suffix) {
            'pm', 'pmax' => 'promax',
            'p' => 'pro',
            default => $suffix,
        };

        return preg_replace('/\s+/', '', mb_strtolower(($match[1] ?? '').' '.$suffix)) ?: null;
    }

    private function containsBoundedModel(string $haystack, string $candidate): bool
    {
        $offset = 0;
        while (($position = mb_strpos($haystack, $candidate, $offset)) !== false) {
            $before = $position > 0 ? mb_substr($haystack, $position - 1, 1) : '';
            $afterPosition = $position + mb_strlen($candidate);
            $after = $afterPosition < mb_strlen($haystack) ? mb_substr($haystack, $afterPosition, 1) : '';
            if (($before === '' || ! preg_match('/[\pL\pN]/u', $before))
                && ($after === '' || ! preg_match('/[\pL\pN]/u', $after))) {
                return true;
            }
            $offset = $position + 1;
        }

        return false;
    }

    private function applyActivationAttribute(array &$attributes, int $modelId, string $activation): void
    {
        if (! array_key_exists($modelId, $this->activationAttributes)) {
            $this->activationAttributes[$modelId] = Attribute::query()->where('is_active', true)
                ->visibleForModel($modelId)->with('optionRestrictions')
                ->where(fn ($query) => $query->where('slug', 'activation_status')->orWhere('name', 'like', '%ACT/NOT%'))
                ->orderByRaw("CASE WHEN slug = 'activation_status' THEN 0 ELSE 1 END")->first();
        }
        $attribute = $this->activationAttributes[$modelId];
        if (! $attribute) {
            return;
        }

        unset($attributes[$attribute->id]);
        foreach ($attribute->optionsForModel($modelId) as $option) {
            $normalized = preg_replace('/[\s\x{200C}_-]+/u', '', mb_strtolower(trim($option)));
            $status = match ($normalized) {
                'active', 'act', 'a', 'اکتیو', 'اکت', 'فعال' => 'Active',
                'notact', 'notactive', 'not', 'nat', 'ناتاکتیو', 'ناتاکت', 'غیرفعال' => 'NotACT',
                default => null,
            };
            if ($status === $activation) {
                $attributes[$attribute->id] = $option;

                return;
            }
        }
    }

    private function attributeId(string $slug): ?int
    {
        if (! array_key_exists($slug, $this->attributeIds)) {
            $this->attributeIds[$slug] = Attribute::query()->where('slug', $slug)->value('id');
        }

        return $this->attributeIds[$slug] ? (int) $this->attributeIds[$slug] : null;
    }

    private function brandKey(int $brandId): string
    {
        return Str::lower((string) Brand::query()->whereKey($brandId)->value('name_en'));
    }

    /** @param array<string, mixed> $row */
    private function dedupeKey(array $row): string
    {
        return sha1(json_encode([
            $row['brand_id'], $row['phone_model_id'], $row['price'], $row['color'], $row['part_number'], $row['registered'], $row['cycle'], $row['description'], $row['attributes'],
        ], JSON_UNESCAPED_UNICODE));
    }
}
