<?php

namespace App\Services\ListingImport\Parsers;

use App\Services\ListingImport\AbstractListingImportParser;
use App\Support\RegistrationStatus;

class AtKalaParser extends AbstractListingImportParser
{
    private const PRODUCT_LINE = '/^(?<color>[^\pL\pN]+)?(?:iphone\s*)?(?<model>(?:\d{1,2}|xs|max|se).*?)\s+(?<storage>\d{2,4}\s*(?:gb?|tb))\s+(?<part>[a-z]{2,4})\b(?:\s*(?<battery>\d{1,3})\s*(?:bt|%)?)?/iu';

    public static function supportsGroupedColorInventory(string $text): bool
    {
        $hasRegistrationCue = (bool) preg_match('/بدون\h*کد|فاقد\h*کد|باکد|با\h+کد|رجیستر(?:ی)?|registered|unregistered/iu', $text);
        $symbols = array_keys(self::COLORS);
        usort($symbols, fn (string $left, string $right): int => mb_strlen($right) <=> mb_strlen($left));
        $pattern = '~'.implode('|', array_map(fn (string $symbol): string => preg_quote($symbol, '~'), $symbols)).'~u';

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            if (! preg_match(self::PRODUCT_LINE, trim($line))) {
                continue;
            }
            if ($hasRegistrationCue) {
                return true;
            }
            preg_match_all($pattern, $line, $matches);
            if (count(array_unique($matches[0] ?? [])) > 1) {
                return true;
            }
        }

        return false;
    }

    public function parse(string $text, ?string $defaultDate = null): array
    {
        $lines = $this->lines($text);
        $items = [];
        $inheritedRegistrationStatus = null;
        for ($i = 0; $i < count($lines); $i++) {
            $line = $lines[$i];
            $lineRegistrationStatus = $this->registrationStatus($line);
            if ($lineRegistrationStatus !== null) {
                $inheritedRegistrationStatus = $lineRegistrationStatus;
            }
            if (! preg_match(self::PRODUCT_LINE, $line, $match)) {
                continue;
            }

            $price = null;
            $battery = filled($match['battery'] ?? null) ? (int) $match['battery'] : null;
            $rawLines = [$line];
            for ($j = $i + 1; $j < count($lines); $j++) {
                if (preg_match(self::PRODUCT_LINE, $lines[$j])) {
                    break;
                }
                if ($this->registrationStatus($lines[$j]) !== null) {
                    break;
                }
                if (str_contains($lines[$j], '💰')) {
                    $price = $this->price($lines[$j]);
                    $rawLines[] = $lines[$j];
                }
                if (($lineBattery = $this->battery($lines[$j])) !== null) {
                    $battery = $lineBattery;
                    $rawLines[] = $lines[$j];
                }
            }

            $registrationStatus = $lineRegistrationStatus ?? $inheritedRegistrationStatus;
            $registered = RegistrationStatus::registered($registrationStatus);
            $extra = [
                'part_number' => strtoupper($match['part']),
                'registered' => $registered,
                'registration_status' => in_array($registrationStatus, [RegistrationStatus::UNREGISTERED, RegistrationStatus::OWNER, RegistrationStatus::OTHER], true)
                    ? $registrationStatus
                    : null,
            ];
            $modelText = 'iphone '.$match['model'].' '.$match['storage'].' '.$match['part'];
            $colorSymbols = $this->colorSymbols($line);
            $colors = $colorSymbols === []
                ? [$this->color($line) ?? $this->color($match['color'] ?? '')]
                : array_map(fn (string $symbol): ?string => $this->color($symbol), $colorSymbols);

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
                $items[] = $this->row(implode("\n", $rowLines), $modelText, $color, $price, $battery, $extra);
            }
        }

        return $this->result($items, $text, $defaultDate);
    }

    /** @return array<int, string> */
    private function colorSymbols(string $line): array
    {
        $symbols = array_keys(self::COLORS);
        usort($symbols, fn (string $left, string $right): int => mb_strlen($right) <=> mb_strlen($left));
        $pattern = '~'.implode('|', array_map(fn (string $symbol): string => preg_quote($symbol, '~'), $symbols)).'~u';

        preg_match_all($pattern, $line, $matches);

        return array_values(array_unique($matches[0] ?? []));
    }

    private function registrationStatus(string $line): ?string
    {
        $detected = RegistrationStatus::detect($line);
        if ($detected !== RegistrationStatus::UNKNOWN) {
            return $detected;
        }

        if (preg_match('/بدون\h*کد|فاقد\h*کد/u', $line)) {
            return RegistrationStatus::UNREGISTERED;
        }

        if (preg_match('/باکد|با\h+کد|(?:^|[^\p{L}\p{N}])رجیستر(?:ی)?(?:$|[^\p{L}\p{N}])/u', $line)) {
            return RegistrationStatus::REGISTERED;
        }

        return null;
    }
}
