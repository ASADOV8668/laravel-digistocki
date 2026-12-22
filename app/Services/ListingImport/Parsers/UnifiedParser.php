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

    private const MODEL = '/^(?:'.self::EMOJI.'|\s)*(?<model>(?:apple\s+)?(?:(?:iphone|آیفون|ایفون)\s*)?(?:\d{1,2}(?!\d|[.,\/%٪])(?=\s|$|pro|plus|mini|normal|max)|xs(?:\s*max)?\b|xr\b|se\b|duo\b).*|(?:galaxy|samsung|xiaomi|redmi|poco)\b.*)/iu';

    private const PRICE = '/(?<!\d)(\d{1,4}(?:[.,٬،\/]\d{3}){1,3}|\d{5,12})(?:\s*(m|تومان))?(?!\d)/iu';

    private const CAPACITY = '\d{1,4}\h*(?:[gt]b?|گیگ(?:ابایت)?|ترابایت)(?![\pL\pN])';

    private const CAPACITY_HEADING = '/^(?:'.self::EMOJI.'|\h)*'.self::CAPACITY.'(?=\h*(?:\||$))/iu';

    private const PART = '/\b(ZAA|ZA|CHA|CH|LLA|LL|JPA|JAP|JP|AE|AH|HN|B|KH|TA|TH|VN)\b/i';

    private const ATKALA_PRODUCT = '/^(?<prefix>[^\pL\pN]+)?(?:iphone\s*)?(?<model>(?:\d{1,2}|xs|max|se).*?)\s+(?<storage>\d{2,4}\s*(?:gb?|tb))\s+(?<part>[a-z]{2,4})\b(?:\s*(?<battery>\d{1,3})\s*(?:bt|%)?)?/iu';

    private const BAMATEL_PRODUCT = '/^(?<prefix>[^\pL\pN]+)?(?<model>(?:iphone\s*)?(?:\d{1,2}(?!\d)|xs(?:\s*max)?|xr|se)\b.*)$/iu';

    public function __construct(private readonly array $colorSymbols = []) {}

    private ?array $knownColorSymbols = null;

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

        if (! self::supportsGroupedPrices($text)) {
            if ($this->isAtKalaInventory($lines)) {
                return $this->parseAtKalaInventory($lines, $text, $defaultDate);
            }
            if ($this->isFratelInventory($lines)) {
                return $this->parseFratelInventory($lines, $text, $defaultDate);
            }
            if ($this->isBamaTelInventory($lines)) {
                return $this->parseBamaTelInventory($lines, $text, $defaultDate);
            }
        }

        $items = [];
        $header = null;
        $headerActivation = null;
        $record = null;
        $priceBlock = null;
        $inheritedRegistrationStatus = null;

        foreach ($lines as $line) {
            if ($this->isRegistrationHeading($line) && ($status = $this->registrationStatus($line)) !== null) {
                $inheritedRegistrationStatus = $status;
            }
            if (str_contains($line, '|') && preg_match(self::MODEL, $line, $model) && $this->linePrice($line) === null) {
                if (($record['price'] ?? null) !== null) {
                    $this->appendRecord($items, $record);
                }
                $record = $header = null;
                $headerActivation = null;
                $priceBlock = $this->priceBlock($model['model'], $line, $inheritedRegistrationStatus);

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
            $priceBlock = null;

            $heading = preg_match('/^‼️?\s*(.*?)\s*‼️?$/u', $line, $title);
            $modelLine = preg_match(self::MODEL, $heading ? $title[1] : $line, $model);
            $price = $heading ? null : $this->linePrice($line);

            if (! $modelLine && $record !== null && $price === null
                && ($this->colorSymbolsInLine($line) !== [] || $this->color($line) !== null)) {
                $previous = $record;
                $this->appendRecord($items, $previous);
                $record = [
                    'model' => $previous['model'],
                    'lines' => [$line],
                    'price' => null,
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
                $headerActivation = null;
                if ($heading) {
                    continue;
                }
                $record = ['model' => $model['model'], 'lines' => [$line], 'price' => $price, 'registration_status' => $inheritedRegistrationStatus];
            } elseif ($record !== null) {
                $record['lines'][] = $line;
                $record['price'] ??= $price;
            } elseif ($header !== null && $price !== null) {
                $record = ['model' => $header, 'lines' => [$line], 'price' => $price, 'activation' => $headerActivation, 'registration_status' => $inheritedRegistrationStatus];
            }
        }

        $this->appendRecord($items, $record);

        return $this->result($items, $text, $defaultDate);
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

    private function isAtKalaInventory(array $lines): bool
    {
        foreach ($lines as $index => $line) {
            if (! preg_match(self::ATKALA_PRODUCT, $line)) {
                continue;
            }
            for ($next = $index + 1; $next < count($lines); $next++) {
                if (preg_match(self::ATKALA_PRODUCT, $lines[$next])) {
                    break;
                }
                if ($this->linePrice($lines[$next]) !== null) {
                    return true;
                }
            }
        }

        return false;
    }

    private function parseAtKalaInventory(array $lines, string $text, ?string $defaultDate): array
    {
        $items = [];
        $inheritedRegistrationStatus = null;

        for ($i = 0; $i < count($lines); $i++) {
            $line = $lines[$i];
            $lineRegistrationStatus = $this->registrationStatus($line);
            if ($this->isRegistrationHeading($line) && $lineRegistrationStatus !== null) {
                $inheritedRegistrationStatus = $lineRegistrationStatus;
            } elseif ($lineRegistrationStatus !== null) {
                $inheritedRegistrationStatus = $lineRegistrationStatus;
            }
            if (! preg_match(self::ATKALA_PRODUCT, $line, $match)) {
                continue;
            }

            $price = null;
            $itemRegistration = $lineRegistrationStatus;
            $battery = filled($match['battery'] ?? null) ? (int) $match['battery'] : null;
            $rawLines = [$line];
            for ($j = $i + 1; $j < count($lines); $j++) {
                if (preg_match(self::ATKALA_PRODUCT, $lines[$j])) {
                    break;
                }
                if (($status = $this->registrationStatus($lines[$j])) !== null) {
                    if ($price !== null) {
                        break;
                    }
                    $itemRegistration = $status;
                    $rawLines[] = $lines[$j];
                    continue;
                }
                if (($linePrice = $this->linePrice($lines[$j])) !== null) {
                    $price = $linePrice;
                    $rawLines[] = $lines[$j];
                }
                if (($lineBattery = $this->battery($lines[$j])) !== null) {
                    $battery = $lineBattery;
                    $rawLines[] = $lines[$j];
                }
            }

            $registrationStatus = $itemRegistration ?? $inheritedRegistrationStatus;
            $modelText = 'iphone '.$match['model'].' '.$match['storage'].' '.$match['part'];
            $colorSymbols = $this->colorSymbolsInLine($line);
            $colors = $colorSymbols === []
                ? [$this->color($line) ?? $this->color($match['prefix'] ?? '')]
                : array_map(fn (string $symbol): ?string => $this->colorFromSymbol($symbol), $colorSymbols);

            foreach ($colors as $colorIndex => $color) {
                $rowLines = $rawLines;
                if ($colorSymbols !== []) {
                    $singleColorLine = $line;
                    foreach ($colorSymbols as $symbol) {
                        if ($symbol !== $colorSymbols[$colorIndex]) {
                            $singleColorLine = str_replace($symbol, '', $singleColorLine);
                        }
                    }
                    $rowLines[0] = $singleColorLine;
                }
                $items[] = $this->row(implode("\n", $rowLines), $modelText, $color, $price, $battery, [
                    'part_number' => strtoupper($match['part']),
                    'registered' => $this->registeredValue($registrationStatus),
                    'registration_status' => $registrationStatus,
                ]);
            }
        }

        return $this->result($items, $text, $defaultDate);
    }

    private function isFratelInventory(array $lines): bool
    {
        foreach ($lines as $index => $line) {
            if (! str_contains($line, '‼') || ! preg_match('/^‼️?\s*(.+?)\s*‼️?$/u', $line, $heading)) {
                continue;
            }
            if (! preg_match(self::MODEL, trim($heading[1]))) {
                continue;
            }
            for ($next = $index + 1; $next < count($lines); $next++) {
                if (str_contains($lines[$next], '‼')) {
                    break;
                }
                if ($this->linePrice($lines[$next]) !== null) {
                    return true;
                }
            }
        }

        return false;
    }

    private function parseFratelInventory(array $lines, string $text, ?string $defaultDate): array
    {
        $items = [];
        $header = null;
        $inheritedRegistrationStatus = null;

        foreach ($lines as $line) {
            if ($this->isRegistrationHeading($line) && ($status = $this->registrationStatus($line)) !== null) {
                $inheritedRegistrationStatus = $status;
            }
            if (str_contains($line, '‼') && preg_match('/^‼️?\s*(.+?)\s*‼️?$/u', $line, $match)) {
                $header = trim($match[1]);
                continue;
            }
            if (! $header) {
                continue;
            }

            $withoutBattery = preg_replace('/🔋\s*\d{1,3}%/u', '', $line) ?? $line;
            $price = $this->linePrice($withoutBattery);
            if ($price === null) {
                continue;
            }

            $battery = $this->battery($line);
            $modelText = preg_match('/\b(?:s\d|a\d|redmi|poco|galaxy)\b/i', $header) ? $header : 'iphone '.$header;
            $lineRegistrationStatus = $this->registrationStatus($line);
            $registrationStatus = $lineRegistrationStatus ?? $inheritedRegistrationStatus;
            $note = trim(preg_replace('/(?:💵|💰|قیمت|\bprice\b)\s*[:=：-]?\s*[\d.,٬،\/]+/iu', '', $withoutBattery) ?? $withoutBattery);
            $note = trim(str_replace(['✅', '🚫', '🔋'], '', $note));
            $items[] = $this->row($line, $modelText, $this->color($withoutBattery), $price, $battery, [
                'registered' => $this->registeredValue($registrationStatus),
                'registration_status' => $registrationStatus,
                'description' => $note,
            ]);
        }

        return $this->result($items, $text, $defaultDate);
    }

    private function isBamaTelInventory(array $lines): bool
    {
        for ($index = 0; $index < count($lines); $index++) {
            if (! preg_match(self::BAMATEL_PRODUCT, $lines[$index])) {
                continue;
            }
            $details = [];
            for ($next = $index + 1; $next < min($index + 5, count($lines)); $next++) {
                if (preg_match(self::BAMATEL_PRODUCT, $lines[$next])) {
                    break;
                }
                if ($this->linePrice($lines[$next]) !== null) {
                    $detailText = implode(' ', $details);
                    if (preg_match('/\bcycle\b|\b(?:ZAA|ZA|CHA|CH|LLA|LL|JPA|JAP|JP|AE|AH|HN|KH|TA|TH|VN)\b|رجیستر|registered|unregistered/iu', $detailText)) {
                        return true;
                    }
                    break;
                }
                $details[] = $lines[$next];
            }
        }

        return false;
    }

    private function parseBamaTelInventory(array $lines, string $text, ?string $defaultDate): array
    {
        $items = [];
        $inheritedRegistrationStatus = null;

        for ($i = 0; $i < count($lines); $i++) {
            $line = $lines[$i];
            if ($this->isRegistrationHeading($line) && ($status = $this->registrationStatus($line)) !== null) {
                $inheritedRegistrationStatus = $status;
            }
            if (! preg_match(self::BAMATEL_PRODUCT, $line, $match)) {
                continue;
            }

            $rawLines = [$line];
            $detailLines = [];
            $price = null;
            $priceIndex = null;
            for ($j = $i + 1; $j < min($i + 5, count($lines)); $j++) {
                if (preg_match(self::BAMATEL_PRODUCT, $lines[$j])) {
                    break;
                }
                if (($linePrice = $this->linePrice($lines[$j])) !== null) {
                    $price = $linePrice;
                    $priceIndex = $j;
                    $rawLines[] = $lines[$j];
                    break;
                }
                $detailLines[] = $lines[$j];
                $rawLines[] = $lines[$j];
            }
            if ($price === null) {
                continue;
            }

            if (isset($lines[$priceIndex + 1]) && $this->registrationStatus($lines[$priceIndex + 1]) !== null) {
                $detailLines[] = $lines[++$priceIndex];
                $rawLines[] = $lines[$priceIndex];
                $i = $priceIndex;
            } else {
                $i = $priceIndex;
            }

            $details = implode(' ', $detailLines);
            $modelText = preg_match('/\b(?:s\d|a\d|redmi|poco|galaxy|watch|airpods|ps5|vertu)\b/i', $match['model'])
                ? $match['model'].' '.$details
                : 'iphone '.$match['model'].' '.$details;
            $lineRegistrationStatus = $this->registrationStatus($details);
            $registrationStatus = $lineRegistrationStatus ?? $inheritedRegistrationStatus;
            $partNumber = preg_match(self::PART, $details, $part) ? strtoupper($part[1]) : null;
            $cycle = preg_match('/cycle\s*:?\s*(\d+)/i', $details, $cycleMatch) ? (int) $cycleMatch[1] : null;
            $colors = $this->colorSymbolsInLine($details);
            if ($colors === []) {
                $colors = [$this->color($details) ?? $this->color($match['prefix'] ?? '')];
            } else {
                $colors = array_map(fn (string $symbol): ?string => $this->colorFromSymbol($symbol), $colors);
            }

            foreach ($colors as $color) {
                $items[] = $this->row(implode("\n", $rawLines), $modelText, $color, $price, $this->battery($details), [
                    'part_number' => $partNumber,
                    'registered' => $this->registeredValue($registrationStatus),
                    'registration_status' => $registrationStatus,
                    'cycle' => $cycle,
                    'description' => trim(str_replace(['رجیستر ✅', '✅'], '', $details)),
                ]);
            }
        }

        return $this->result($items, $text, $defaultDate);
    }

    private function registrationStatus(string $line): ?string
    {
        $text = str_replace("\u{200C}", ' ', $line);
        $text = preg_replace('/بدونه\s+رجیستر/u', 'بدون رجیستر', $text) ?? $text;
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
        if (preg_match('/(?:بدون|فاقد)\h*کد/u', $text)) {
            return $this->configuredRegistrationOption(['بدون رجیستر', 'رجیستر نشده', 'رجیستر ندارد'], RegistrationStatus::UNREGISTERED);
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
            && ! preg_match(self::MODEL, $line)
            && ! preg_match(self::ATKALA_PRODUCT, $line);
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
            $block = $next;

            return true;
        }

        if (preg_match('/^[─━═—–_-]{2,}$/u', $line)) {
            return true;
        }

        $pairs = [];
        foreach (explode('|', $line) as $segment) {
            $segment = trim($segment);
            $hasColorOnly = $this->linePrice($segment) === null && ($this->colorSymbolsInLine($segment) !== [] || $this->color($segment) !== null);
            if ((! preg_match(self::SYMBOL_PRICE_LINE, $segment) || ($price = $this->linePrice($segment)) === null) && ! $hasColorOnly) {
                return false;
            }
            $price ??= null;
            $pairs[] = [$segment, $price];
        }
        foreach ($pairs as [$segment, $price]) {
            $this->appendRecord($items, [
                'model' => $block['model'], 'lines' => array_filter([$block['heading'], $block['status_line'], $segment]), 'price' => $price,
                'activation' => $block['activation'], 'color' => $this->color($segment), 'color_source' => $segment,
                'registration_status' => $block['registration_status'] ?? null,
            ]);
        }

        return true;
    }

    private function priceBlock(string $model, string $heading, ?string $registrationStatus = null): array
    {
        $fields = explode('|', $heading);
        $status = trim((string) end($fields));

        return [
            'model' => $model,
            'heading' => $heading,
            'activation' => $this->activationLine($status),
            'status_line' => null,
            'registration_status' => $registrationStatus,
        ];
    }

    private function activationLine(string $line): ?string
    {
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
        $modelText = preg_match('/^(?:galaxy|samsung|xiaomi|redmi|poco)\b/iu', $model)
            ? $model
            : 'iphone '.strtr(preg_replace('/^(?:apple\s+)?(?:(?:iphone|آیفون|ایفون)\s*)?/iu', '', $model), [
                'پرو مکس' => 'Pro Max', 'پرومکس' => 'Pro Max', 'پرو' => 'Pro', 'پلاس' => 'Plus', 'مینی' => 'Mini',
            ]);
        $details = str_replace(["\u{FE0E}", "\u{FE0F}"], '', $raw);
        $activation = $record['activation'] ?? null;
        if ($activation === null && preg_match('/\b(not\s+active|not|active)\h*\$/iu', $details, $status)) {
            $activation = mb_strtolower($status[1]) === 'active' ? 'Active' : 'NotACT';
        }
        $registration = $this->registrationStatus($details) ?? ($record['registration_status'] ?? RegistrationStatus::UNKNOWN);
        $part = preg_match(self::PART, $model.' '.$details, $partNumber)
            ? strtoupper($partNumber[1]) : null;
        $storage = preg_match('/(?<!\d)(\d{1,4})\s*(گیگ(?:ابایت)?|ترابایت)(?![\pL\pN])/u', $model.' '.$details, $capacity)
            ? (int) $capacity[1] * ($capacity[2] === 'ترابایت' ? 1024 : 1)
            : $this->storage($model.' '.$details);
        if ($storage === null && preg_match('/\s+(32|64|128|256|512|1024|2048)(?!\d|[.,\/%٪])(?=\s|$)/u', $model, $capacity)) {
            $storage = (int) $capacity[1];
        }

        preg_match_all('/\(([^()]*[\pL][^()]*)\)/u', $details, $notes);
        $configuredColor = $this->configuredColor($record['color_source'] ?? $details);
        $color = $configuredColor ?? (array_key_exists('color', $record) ? $record['color'] : ($this->color($details) ?? $this->color($model)));
        $items[] = $this->row($raw, $modelText, $color, $record['price'], $this->battery($details), [
            'storage' => $storage,
            'registered' => array_key_exists('registered', $record)
                ? $record['registered']
                : $this->registeredValue($registration),
            'registration_status' => $registration,
            'part_number' => $part,
            'activation_status' => $activation,
            'configured_color' => $configuredColor,
            'cycle' => preg_match('/\bcycle\s*:?\s*(\d+)/i', $details, $cycle) ? (int) $cycle[1] : null,
            'description' => implode(' ', $notes[1]),
        ]);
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
        $legacyGrouping = preg_match('/^\d{4}[.,\/]\d{3}$/D', $price[1]);

        return $unit === 'm' || ($unit !== 'تومان' && ($amount < 1000000 || $legacyGrouping)) ? $amount * 1000 : $amount;
    }
}
