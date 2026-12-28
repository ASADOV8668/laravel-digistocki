<?php

namespace App\Services\ListingImport;

use App\Support\PersianDigits;

/** Canonicalizes common Persian/Arabic text variants without removing emoji evidence. */
final class ImportTextNormalizer
{
    public function normalize(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r", "\u{FEFF}", "\u{0640}"], ["\n", "\n", '', ''], $text);
        $text = PersianDigits::toEnglish($text);
        $text = strtr($text, [
            'ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ۀ' => 'ه', 'ة' => 'ه',
            'ؤ' => 'و', 'ئ' => 'ی',
            "\u{200D}" => "\u{200C}",
        ]);
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $text) ?? $text;
        $text = preg_replace('/[\t\x{00A0} ]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */u', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }
}
