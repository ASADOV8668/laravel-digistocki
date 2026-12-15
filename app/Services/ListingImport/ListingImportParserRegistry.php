<?php

namespace App\Services\ListingImport;

use App\Models\ListingImportParser as ListingImportParserModel;
use App\Services\ListingImport\Parsers\PatternParser;
use App\Services\ListingImport\Parsers\UnifiedParser;

class ListingImportParserRegistry
{
    private const LEGACY_PARSER_CLASSES = [
        'App\\Services\\ListingImport\\Parsers\\AtKalaParser',
        'App\\Services\\ListingImport\\Parsers\\BamaTelParser',
        'App\\Services\\ListingImport\\Parsers\\FratelParser',
    ];

    public function make(ListingImportParserModel $parser): ListingImportParser
    {
        $class = $parser->class_name;
        if ($parser->pattern !== null) {
            return new PatternParser($parser->pattern, $parser->symbol_map ?? []);
        }

        if (in_array($class, [...self::LEGACY_PARSER_CLASSES, UnifiedParser::class], true)) {
            return new UnifiedParser(($parser->symbol_map ?? [])['color'] ?? []);
        }

        abort_unless(is_a($class, ListingImportParser::class, true), 500, 'کلاس Parser ایمپورت معتبر نیست.');

        return app($class);
    }
}
