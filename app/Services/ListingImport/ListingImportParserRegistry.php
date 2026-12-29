<?php

namespace App\Services\ListingImport;

use App\Models\ListingImportParser as ListingImportParserModel;
use App\Services\ListingImport\Parsers\PatternParser;
use App\Services\ListingImport\Parsers\UnifiedParser;

class ListingImportParserRegistry
{
    public function make(ListingImportParserModel $parser, ?string $defaultPriceUnit = null): ListingImportParser
    {
        $class = $parser->class_name;
        if ($parser->pattern !== null) {
            return new PatternParser($parser->pattern, $parser->symbol_map ?? []);
        }

        if ($class === UnifiedParser::class) {
            return new UnifiedParser(($parser->symbol_map ?? [])['color'] ?? [], $defaultPriceUnit);
        }

        abort_unless(is_a($class, ListingImportParser::class, true), 500, 'کلاس Parser ایمپورت معتبر نیست.');

        return app($class);
    }
}
