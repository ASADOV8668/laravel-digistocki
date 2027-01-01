<?php

namespace App\Services\ListingImport\Parsers;

use App\Models\Attribute;
use App\Models\ListingImportTerm;
use App\Services\ListingImport\AbstractListingImportParser;
use App\Support\PersianDigits;
use App\Support\RegistrationStatus;

class UnifiedParser extends AbstractListingImportParser
{
    private const EMOJI = '(?:(?=[\p{Extended_Pictographic}\p{Regional_Indicator}]|[0-9#*]\x{FE0F}?\x{20E3})\X)';

    private const SYMBOL_PRICE_LINE = '/^[^\pL\pN\s]+\h*\d/u';

    private const MODEL = '/^(?:'.self::EMOJI.'|\s)*(?<model>(?:apple\s+)?(?:(?:iphone|آیفون|ایفون)\s*)?(?:\d{1,2}(?!\d|[.,\/%٪])(?=\s|$|pro|plus|mini|normal|max|pm|pmax)|xs(?:\s*max)?\b|xr\b|se\b|duo\b).*|(?:galaxy|samsung|xiaomi|redmi|poco)\b.*|(?:سامسونگ|گلکسی|شیائومی|شیاومی|ردمی|پوکو)(?=\s|$).*|(?:s|a)\d{1,2}(?=\s|$).*)/iu';

    private const PRICE = '/(?<!\d)(\d{1,4}(?:[.,٬،\/]\d{3}){1,3}|\d{5,12})(?:\s*(m|million|میلیون|هزار|تومان|تومن|ریال|rial))?(?!\d)/iu';

    private const CAPACITY = '\d{1,4}\h*(?:[gt]b?|گیگ(?:ابایت)?|ترابایت)(?![\pL\pN])';

    private const CAPACITY_HEADING = '/^(?:'.self::EMOJI.'|\h)*'.self::CAPACITY.'(?=\h*(?:\||$))/iu';

    private const PART = '/\b(CH\/A|ZAA|ZA|CHA|CH|LLA|LL|JPA|JAP|JP|AE|AH|HN|B|KH|TA|TH|VN)\b/i';

    public function __construct(private readonly array $colorSymbols = [], private readonly ?string $defaultPriceUnit = null) {}

    private ?array $knownColorSymbols = null;

    private ?array $colorTermValues = null;

    public static function supportsGroupedPrices(string $text): bool
    {
        $hasModel = false;
        $priceLines = 0;
        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim(PersianDigits::toEnglish($line));
            if (preg_match(self::MODEL, $line)) {
                if (str_contains($line, '|') && ! preg_match(self::PRICE, $line)) {
                    return true;
                }
                $hasModel = true;
                $priceLines = 0;
            } elseif ($hasModel) {
                if (preg_match(self::CAPACITY_HEADING, $line)
                    || (preg_match(self::SYMBOL_PRICE_LINE, $line) && preg_match(self::PRICE, $line) && ++$priceLines > 1)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function parse(string $text, ?string $defaultDate = null): array
    {
        $text = $this->normalizeCompactInventory($text);
        $lines = $this->lines($this->clean($text));

        $items = [];
        $header = null;
        $headerActivation = null;
        $inheritedActivation = null;
        $record = null;
        $priceBlock = null;
        $inheritedRegistrationStatus = null;

        foreach ($lines as $line) {
            // Telegram/WhatsApp link, media-code, hashtag, and promotional
            // footer lines are metadata. They must not close a priced item or
            // become a new item through a bare number such as "9500".
            if ($this->isNonListingLine($line)) {
                continue;
            }

            // A standalone activation heading can precede the first model.
            $headingActivation = $this->activationLine($line);
            if ($headingActivation !== null) {
                $inheritedActivation = $headingActivation;
                if ($header === null && $record === null && $priceBlock === null) {
                    continue;
                }
            }
            // Contact and shop footer lines do not describe inventory.
            if (preg_match('/^(?:🏬|🏪|📞|☎|📱\s*0\d|همراه همیشگی)/u', $line)) {
                $this->flushPriceBlock($items, $priceBlock);
                if (($record['price'] ?? null) !== null) {
                    $this->appendRecord($items, $record);
                }
                $record = $header = $priceBlock = null;

                continue;
            }
            if ($this->isRegistrationHeading($line) && ($status = $this->registrationStatus($line)) !== null) {
                $this->flushPriceBlock($items, $priceBlock);
                $priceBlock = null;
                if (($record['price'] ?? null) !== null) {
                    $this->appendRecord($items, $record);
                    $record = null;
                }
                $inheritedRegistrationStatus = $status;
            }
            if (str_contains($line, '|') && preg_match(self::MODEL, $line, $model) && $this->linePrice($line) === null) {
                $this->flushPriceBlock($items, $priceBlock);
                if (($record['price'] ?? null) !== null) {
                    $this->appendRecord($items, $record);
                }
                $record = $header = null;
                $headerActivation = null;
                $priceBlock = $this->priceBlock($model['model'], $line, $inheritedRegistrationStatus);
                $priceBlock['activation'] ??= $inheritedActivation;

                continue;
            }
            if ($priceBlock === null && $header !== null && preg_match(self::CAPACITY_HEADING, $line)) {
                if (($record['price'] ?? null) !== null) {
                    $this->appendRecord($items, $record);
                }
                $priceBlock = $this->priceBlock($header, $header, $inheritedRegistrationStatus);
                $priceBlock['activation'] ??= $headerActivation;
                $record = $header = $headerActivation = null;
            }
            if ($priceBlock !== null && $this->readPriceBlock($items, $priceBlock, $line)) {
                continue;
            }
            $this->flushPriceBlock($items, $priceBlock);
            $priceBlock = null;

            $heading = preg_match('/^‼️?\s*(.*?)\s*‼️?$/u', $line, $title);
            $price = $heading ? null : $this->linePrice($line);
            $priceLineOnly = ! $heading && preg_match('/^(?:💵|💰|قیمت|\bprice\b)/iu', $line) === 1;
            $modelLine = ! $priceLineOnly && preg_match(self::MODEL, $heading ? $title[1] : $line, $model);

            if (! $modelLine && $record !== null && $record['price'] !== null && $price === null
                && ($this->colorSymbolsInLine($line) !== [] || $this->color($line) !== null)) {
                $previous = $record;
                $this->appendRecord($items, $previous);
                $record = [
                    'model' => $previous['model'],
                    'lines' => [$line],
                    'price' => null,
                    'activation' => $previous['activation'] ?? $inheritedActivation,
                    'registration_status' => $previous['registration_status'] ?? $inheritedRegistrationStatus,
                ];

                continue;
            }

            if (! $modelLine && $header !== null && ($activation = $this->activationLine($line)) !== null) {
                if (($record['price'] ?? null) !== null) {
                    $this->appendRecord($items, $record);
                    $record = null;
                }
                $headerActivation = $activation;
                if ($record !== null) {
                    $record['activation'] = $activation;
                    $record['lines'][] = $line;
                }

                continue;
            }

            if ($modelLine || ($price !== null && $record !== null && $record['price'] !== null)) {
                $this->appendRecord($items, $record);
                $record = null;
            }

            if ($modelLine) {
                $header = $heading ? $title[1] : $model['model'];
                $headerActivation = $inheritedActivation;
                if ($heading) {
                    continue;
                }
                $record = ['model' => $model['model'], 'lines' => [$line], 'price' => $price, 'activation' => $inheritedActivation, 'registration_status' => $inheritedRegistrationStatus];
            } elseif ($record !== null) {
                $record['lines'][] = $line;
                $record['price'] ??= $price;
            } elseif ($header !== null && $price !== null) {
                $record = ['model' => $header, 'lines' => [$line], 'price' => $price, 'activation' => $headerActivation, 'registration_status' => $inheritedRegistrationStatus];
            }
        }

        $this->flushPriceBlock($items, $priceBlock);
        $this->appendRecord($items, $record);

        return $this->result($items, $text, $defaultDate);
    }

    private function isNonListingLine(string $line): bool
    {
        if (preg_match('/^\h*(?:🔗|📹|🎥|🎞️|🎬)\h*(?:(?:➡️|→|➜|>)\h*)?/u', $line)) {
            return true;
        }

        // A standalone hashtag is a channel search label, not a product row.
        if (str_contains($line, '#') && ! preg_match(self::MODEL, $line)) {
            return true;
        }

        return preg_match('/(?:استعلام\h*قیمت|ثبت\h*سفارش|موجودی\h*کل|اطلاعیه(?:\h+مهم)?|لطفاً\h*پیش\h+از\h+ثبت|قیمت\h*لحظه[‌\h]*ای|از\h*قیمت\h+به.?روز\h*کالا)/iu', $line) === 1;
    }

    private function normalizeCompactInventory(string $text): string
    {
        $lines = preg_split('/\R/u', $text) ?: [];
        $parts = '(ZAA|ZA|CHA|CH|LLA|LL|JPA|JAP|JP|AE|AH|HN|B|KH|TA|TH|VN)';
        foreach ($lines as &$line) {
            $line = trim($line);
            if ($line === '' || ! preg_match('/\d/u', $line)) {
                continue;
            }
            $emoji = '';
            if (preg_match('/^(?<emoji>[^\pL\pN\s]+)\s*/u', $line, $prefix)) {
                $emoji = $prefix['emoji'];
                $line = substr($line, strlen($prefix[0]));
            }
            $model = null;
            $storage = null;
            $part = null;
            if (preg_match('/^(?<model>\d{1,2}\s*(?:pro\s*max|promax|pro|plus|mini)?|xs\s*max|xr|se)\s*-{2,}\s*(?<storage>\d{2,4})\s*(?:gb?|g)?\s*-{0,3}\s*(?<part>'.$parts.')\b/iu', $line, $match)
                || preg_match('/^(?<model>\d{1,2}\s*(?:pro\s*max|promax|pro|plus|mini)?|xs\s*max|xr|se)\s*-{2,}\s*(?<part>'.$parts.')\s*-{0,3}\s*(?<storage>\d{2,4})\s*(?:gb?|g)?\b/iu', $line, $match)) {
                $model = preg_replace('/\s+/', ' ', trim($match['model']));
                $model = preg_replace_callback('/^(\d{1,2})\s*(pro\s*max|promax|pro|plus|mini)\b/i', static function (array $modelMatch): string {
                    $suffix = preg_replace('/\s+/', '', strtolower($modelMatch[2]));
                    $suffix = ucfirst($suffix === 'promax' ? 'ProMax' : $suffix);

                    return $modelMatch[1].$suffix;
                }, $model) ?? $model;
                $storage = $match['storage'];
                $part = strtoupper($match['part']);
                $line = $emoji.'iPhone '.$model.' '.$storage.'g '.$part;
            } else {
                $line = ($emoji !== '' ? $emoji : '').$line;
            }
        }
        unset($line);

        return implode("\n", $lines);
    }

    private function registrationStatus(string $line): ?string
    {
        $text = str_replace("\u{200C}", ' ', $line);
        $text = preg_replace('/ریجستر(ی?)/u', 'رجیستر$1', $text) ?? $text;
        $text = preg_replace('/بدونه\s+رجیستر/u', 'بدون رجیستر', $text) ?? $text;
        // In import lists, "بدون کد" is the configured shorthand for unregistered.
        if (preg_match('/(?:^|[^\p{L}\p{N}])(?:بدون|فاقد)\h*کد(?![\p{L}\p{N}])/u', $text)) {
            return $this->configuredRegistrationOption(['بدون رجیستر', 'رجیستر نشده', 'رجیستر ندارد'], RegistrationStatus::UNREGISTERED);
        }
        if (preg_match('/رجیستر\h+شرکتی/u', $text)) {
            return $this->configuredRegistrationOption(['رجیستر شرکتی'], 'رجیستر شرکتی');
        }
        if (preg_match('/مصوبه/u', $text)) {
            return $this->configuredRegistrationOption(['مصوبه'], 'مصوبه');
        }
        $detected = RegistrationStatus::detect($text);
        // Explicit negative phrases take precedence over a shorter configured alias.
        if ($detected !== RegistrationStatus::UNREGISTERED
            && ($configured = $this->namedTermValue($text, 'registration_status')) !== null) {
            return $configured;
        }
        if ($detected !== RegistrationStatus::UNKNOWN) {
            return match ($detected) {
                RegistrationStatus::UNREGISTERED => $this->configuredRegistrationOption(['بدون رجیستر', 'رجیستر نشده', 'رجیستر ندارد'], $detected),
                RegistrationStatus::REGISTERED => $this->configuredRegistrationOption(['رجیستر شده', RegistrationStatus::REGISTERED], $detected),
                default => $detected,
            };
        }
        if (preg_match('/ب\h*ا\h*کد|(?:^|[^\p{L}\p{N}])رجیستر(?:ی)?(?:$|[^\p{L}\p{N}])/u', $text)) {
            return $this->configuredRegistrationOption(['رجیستر شده', RegistrationStatus::REGISTERED], RegistrationStatus::REGISTERED);
        }

        return null;
    }

    private function configuredRegistrationOption(array $preferred, string $fallback): string
    {
        $options = Attribute::query()->where('slug', 'registration_status')->value('options') ?? [];
        if (is_string($options)) {
            $options = json_decode($options, true) ?: [];
        }

        foreach ($preferred as $candidate) {
            if (in_array($candidate, $options, true)) {
                return $candidate;
            }
        }

        return $fallback;
    }

    private function registeredValue(?string $status): ?bool
    {
        return match ($status) {
            'رجیستر شده', 'رجیستر شرکتی', RegistrationStatus::OWNER, RegistrationStatus::OTHER => true,
            'بدون رجیستر', 'رجیستر نشده', 'رجیستر ندارد' => false,
            default => RegistrationStatus::registered($status),
        };
    }

    private function isRegistrationHeading(string $line): bool
    {
        return $this->registrationStatus($line) !== null
            && $this->linePrice($line) === null
            && $this->battery($line) === null
            && ! preg_match(self::MODEL, $line);
    }

    private function colorSymbolsInLine(string $line): array
    {
        if ($this->knownColorSymbols === null) {
            $colorId = Attribute::query()->where('slug', 'color')->value('id');
            $termSymbols = ListingImportTerm::query()
                ->whereNotNull('emoji')
                ->where(function ($query) use ($colorId): void {
                    $query->whereNotNull('color_candidates');
                    if ($colorId !== null) {
                        $query->orWhere('attribute_id', $colorId);
                    }
                })
                ->pluck('emoji')
                ->all();
            $this->knownColorSymbols = array_values(array_unique(array_filter(array_merge(
                array_keys(self::COLORS),
                array_keys($this->colorSymbols),
                $termSymbols,
            ))));
            usort($this->knownColorSymbols, fn (string $left, string $right): int => mb_strlen($right) <=> mb_strlen($left));
        }

        if ($this->knownColorSymbols === []) {
            return [];
        }
        $pattern = '~'.implode('|', array_map(fn (string $symbol): string => preg_quote($symbol, '~'), $this->knownColorSymbols)).'~u';
        preg_match_all($pattern, $line, $matches);

        return array_values(array_unique($matches[0] ?? []));
    }

    private function colorFromSymbol(string $symbol): ?string
    {
        return $this->colorSymbols[$symbol] ?? $this->color($symbol);
    }

    private function readPriceBlock(array &$items, array &$block, string $line): bool
    {
        if (($activation = $this->activationLine($line)) !== null) {
            $block['activation'] = $activation;
            $block['status_line'] = $line;

            return true;
        }

        if (preg_match(self::CAPACITY_HEADING, $line)) {
            $model = preg_split('/\h*\|\h*|\h+(?='.self::CAPACITY.')/iu', $block['model'], 2)[0];
            if (! preg_match(self::PART, $line) && preg_match(self::PART, $block['model'], $previousPart)) {
                $model .= ' '.$previousPart[1];
            }
            $next = $this->priceBlock($model.' '.$line, $line, $block['registration_status'] ?? null);
            $next['activation'] ??= $block['activation'];
            $this->flushPriceBlock($items, $block);
            $block = $next;

            return true;
        }

        if (preg_match('/^[─━═—–_-]{2,}$/u', $line)) {
            return true;
        }

        if ($this->linePrice($line) === null
            && ($this->battery($line) !== null || preg_match('/^(?:سری\h+|درجه\h+|\d+\h+ماه\h+تست)/u', $line))) {
            $block['notes'][] = $line;

            return true;
        }

        $pairs = [];
        $segments = array_map('trim', explode('|', $line));
        for ($i = 0; $i < count($segments); $i++) {
            $segment = $segments[$i];
            if ($this->linePrice($segment) === null
                && ($this->colorSymbolsInLine($segment) !== [] || $this->color($segment) !== null)
                && isset($segments[$i + 1])
                && preg_match('/^\d[\d.,٬،\/]*\h*$/u', $segments[$i + 1])) {
                $segment .= ' '.$segments[++$i];
            }
            $segment = trim($segment);
            $price = $this->linePrice($segment);
            $hasColor = $this->colorSymbolsInLine($segment) !== [] || $this->color($segment) !== null;
            $hasColorOnly = $price === null && $hasColor;
            if ((! preg_match(self::SYMBOL_PRICE_LINE, $segment) || $price === null) && ! ($hasColor && $price !== null) && ! $hasColorOnly) {
                return false;
            }
            $price ??= null;
            $pairs[] = [$segment, $price];
        }
        foreach ($pairs as [$segment, $price]) {
            $block['records'][] = [
                'model' => $block['model'], 'lines' => array_filter([$block['heading'], $block['status_line'], $segment]), 'price' => $price,
                'activation' => $block['activation'], 'color' => $this->color($segment), 'color_source' => $segment,
                'registration_status' => $block['registration_status'] ?? null,
            ];
        }

        return true;
    }

    private function flushPriceBlock(array &$items, ?array $block): void
    {
        foreach ($block['records'] ?? [] as $record) {
            $record['lines'] = array_merge($record['lines'], $block['notes'] ?? []);
            $this->appendRecord($items, $record);
        }
    }

    private function priceBlock(string $model, string $heading, ?string $registrationStatus = null): array
    {
        $fields = explode('|', $heading);
        $activation = null;
        foreach (array_slice($fields, 1) as $field) {
            $activation ??= $this->activationLine(trim($field));
        }

        return [
            'model' => $model,
            'heading' => $heading,
            'activation' => $activation,
            'status_line' => null,
            'registration_status' => $registrationStatus,
        ];
    }

    private function activationLine(string $line): ?string
    {
        $configured = $this->namedTermValue($line, 'activation_status', true);
        if ($configured !== null) {
            return match (mb_strtolower(trim($configured))) {
                'اکتیو', 'فعال', 'active', 'act' => 'Active',
                'نات اکتیو', 'غیرفعال', 'غیر فعال', 'not active', 'notact' => 'NotACT',
                default => null,
            };
        }

        if (! preg_match('/^(?:'.self::EMOJI.'|[▫▪•◦\h\x{FE0F}])*(?<status>not\h*act(?:ive)?|nat|act(?:ive)?|نات?[\h\x{200C}]*اکتیو|اکتیو)\h*$/iu', $line, $match)) {
            return null;
        }

        return in_array(mb_strtolower($match['status']), ['act', 'active', 'اکتیو'], true) ? 'Active' : 'NotACT';
    }

    private function appendRecord(array &$items, ?array $record): void
    {
        if ($record === null) {
            return;
        }

        $raw = implode("\n", $record['lines']);
        $model = $record['model'];
        $modelText = preg_match('/^(?:galaxy|samsung|xiaomi|redmi|poco|سامسونگ|گلکسی|شیائومی|شیاومی|ردمی|پوکو)(?=\s|$)/iu', $model)
            ? preg_replace_callback('/^(سامسونگ|گلکسی|شیائومی|شیاومی|ردمی|پوکو)(?=\s|$)/iu', static fn (array $match): string => match (mb_strtolower($match[1])) {
                'سامسونگ', 'گلکسی' => 'Galaxy',
                'شیائومی', 'شیاومی' => 'Xiaomi',
                'ردمی' => 'Redmi',
                'پوکو' => 'Poco',
            }, $model) ?? $model
            : (preg_match('/^(?:s|a)\d{1,2}(?=\s|$)/iu', $model) ? 'Galaxy '.$model : 'iphone '.strtr(preg_replace('/^(?:apple\s+)?(?:(?:iphone|آیفون|ایفون)\s*)?/iu', '', $model), [
                'پرو مکس' => 'Pro Max', 'پرومکس' => 'Pro Max', 'پرو' => 'Pro', 'پلاس' => 'Plus', 'مینی' => 'Mini',
            ]));
        $modelText = preg_replace('/(?<![\pL\pN])(?:نرمال|normal)(?![\pL\pN])/iu', '', $modelText) ?? $modelText;
        $modelText = preg_replace('/\s+(?:32|64|128|256|512|1024|2048)(?:\s*(?:gb|g))?\s*$/iu', '', trim($modelText)) ?? $modelText;
        $details = str_replace(["\u{FE0E}", "\u{FE0F}"], '', $raw);
        $activation = $record['activation'] ?? null;
        if ($activation === null && preg_match('/\b(not\s+active|not|active)\h*\$/iu', $details, $status)) {
            $activation = mb_strtolower($status[1]) === 'active' ? 'Active' : 'NotACT';
        }
        $registration = $this->registrationStatus($details) ?? ($record['registration_status'] ?? RegistrationStatus::UNKNOWN);
        $part = preg_match(self::PART, $model.' '.$details, $partNumber)
            ? strtoupper($partNumber[1]) : null;
        $simType = preg_match('/(?:دوسیم|دو[\h\x{200C}]+سیم|dual[\h-]*sim|2[\h-]*sim)/iu', $details)
            ? 'دو سیم'
            : (preg_match('/(?:تک[\h\x{200C}]*سیم|single[\h-]*sim|1[\h-]*sim)/iu', $details) ? 'تک‌سیم' : null);
        $storage = preg_match('/(?<!\d)(\d{1,4})\s*(گیگ(?:ابایت)?|ترابایت)(?![\pL\pN])/u', $model.' '.$details, $capacity)
            ? (int) $capacity[1] * ($capacity[2] === 'ترابایت' ? 1024 : 1)
            : $this->storage($model.' '.$details);
        if ($storage === null && preg_match('/\s+(32|64|128|256|512|1024|2048)(?!\d|[.,\/%٪])(?=\s|$)/u', $model, $capacity)) {
            $storage = (int) $capacity[1];
        }

        preg_match_all('/\(([^()]*[\pL][^()]*)\)/u', $details, $notes);
        $colorSource = $record['color_source'] ?? $details;
        $symbols = $this->colorSymbolsInLine($colorSource);
        $colorRows = [];
        foreach ($symbols as $symbol) {
            $singleColorRaw = $raw;
            foreach ($symbols as $otherSymbol) {
                if ($otherSymbol !== $symbol) {
                    $singleColorRaw = str_replace($otherSymbol, '', $singleColorRaw);
                }
            }
            $colorRows[] = [
                $singleColorRaw,
                $this->configuredColor($symbol) ?? $this->colorFromSymbol($symbol),
                $this->colorTermValue($symbol),
            ];
        }
        if ($colorRows === []) {
            $colorRows[] = [$raw, $this->configuredColor($colorSource) ?? (array_key_exists('color', $record) ? $record['color'] : ($this->color($details) ?? $this->color($model))), null];
        }

        foreach ($colorRows as [$rowRaw, $color, $explicitColor]) {
            $row = $this->row($rowRaw, $modelText, $color, $record['price'], $this->battery($details), [
                'storage' => $storage,
                'registered' => array_key_exists('registered', $record)
                    ? $record['registered']
                    : $this->registeredValue($registration),
                'registration_status' => $registration,
                'part_number' => $part,
                'sim_type' => $simType,
                'activation_status' => $activation,
                'configured_color' => $color,
                'explicit_color' => $explicitColor,
                'written_color' => isset($record['color_source']) ? str_replace($symbols, '', $colorSource) : null,
                'cycle' => preg_match('/\bcycle\s*:?\s*(\d+)/i', $details, $cycle) ? (int) $cycle[1] : null,
                'description' => implode(' ', $notes[1]),
            ]);
            $items[] = $row;
        }
    }

    private function colorTermValue(string $symbol): ?string
    {
        $this->colorTermValues ??= ListingImportTerm::query()
            ->whereNotNull('attribute_value')
            ->whereHas('attribute', fn ($query) => $query->where('slug', 'color')->where('is_active', true))
            ->pluck('attribute_value', 'emoji')
            ->all();

        return $this->colorTermValues[$symbol] ?? null;
    }

    private function configuredColor(string $text): ?string
    {
        if ($this->colorSymbols === []) {
            return null;
        }
        preg_match_all('/\X/u', $text, $tokens);
        foreach ($tokens[0] as $token) {
            $symbol = mb_strtolower(str_replace(["\u{FE0E}", "\u{FE0F}"], '', PersianDigits::toEnglish(trim($token))));
            $color = $this->colorSymbols[$symbol] ?? null;
            if ($color !== null) {
                return $color;
            }
        }

        return null;
    }

    private function linePrice(string $line): ?int
    {
        if (preg_match('/(?:سلامت\h*باتری|باتری|battery(?:\h+health)?)/iu', preg_replace('/باطری/u', 'باتری', $line) ?? $line)
            && $this->battery($line) !== null) {
            return null;
        }

        $candidate = preg_replace('/(?:🔋\s*\d{1,3}(?:[%٪]|\s*bt)?|\d{1,3}\s*(?:[%٪]|bt|🔋))/iu', '', $line);
        if (preg_match('/(?:💵|💰|قیمت|\bprice\b)\s*[:=：-]?\s*(.+)/iu', $line, $label)) {
            if (preg_match('/^(\d{1,4}(?:[.٫]\d{1,3})?)\h*(هزار|میلیون|میلیارد)(?!\pL)/u', $label[1], $scaled)) {
                $multiplier = match ($scaled[2]) {
                    'هزار' => 1000,
                    'میلیون' => 1000000,
                    'میلیارد' => 1000000000,
                };

                return (int) round((float) str_replace('٫', '.', $scaled[1]) * $multiplier);
            }
            $candidate = preg_replace('/(?<=\d)\h+(?=\d{3}(?!\d))/u', ',', $label[1]);
        }
        if (! preg_match(self::PRICE, $candidate, $price)) {
            return null;
        }

        $amount = (int) preg_replace('/\D/', '', $price[1]);

        $unit = mb_strtolower($price[2] ?? '');
        $legacyGrouping = preg_match('/^\d{1,4}[.,\/]\d{3}$/D', $price[1]);
        $multiplier = match ($unit) {
            // Legacy Persian price lists commonly write 165/000m to mean
            // 165,000 thousand tomans (165 million). Do not apply a second
            // million-scale multiplier to this grouped notation.
            'm' => $legacyGrouping ? 1000 : 1000000,
            'million', 'میلیون' => 1000000,
            'هزار' => 1000,
            'ریال', 'rial' => null,
            'تومان', 'تومن' => 1,
            default => match ($this->defaultPriceUnit) {
                'toman' => 1,
                'thousand_toman' => 1000,
                'million_toman' => 1000000,
                'rial' => null,
                default => ($amount < 1000000 || $legacyGrouping) ? 1000 : 1,
            },
        };

        if ($unit === 'ریال' || $unit === 'rial' || ($unit === '' && $this->defaultPriceUnit === 'rial')) {
            return (int) intdiv($amount, 10);
        }
        if (! is_int($multiplier) || $amount > intdiv(PHP_INT_MAX, $multiplier)) {
            return null;
        }

        return $amount * $multiplier;
    }
}
