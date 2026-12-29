<?php

namespace App\Console\Commands;

use App\Models\ListingImportParser;
use App\Models\PhoneModel;
use App\Services\ListingImport\ListingImportParserRegistry;
use Illuminate\Console\Command;

class EvaluateListingImport extends Command
{
    protected $signature = 'listing-import:evaluate {file? : JSONL file with text and expected_model/expected_price fields}';

    protected $description = 'Evaluate unified listing import against a labelled JSONL sample set.';

    public function handle(ListingImportParserRegistry $registry): int
    {
        $path = $this->argument('file') ?: base_path('tests/fixtures/listing-import-labeled.jsonl');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('Evaluation file cannot be read.');

            return self::FAILURE;
        }
        $parserModel = ListingImportParser::query()->where('key', 'unified_price_list')->first();
        if (! $parserModel) {
            $this->error('Unified parser is not configured in the database.');

            return self::FAILURE;
        }
        if (! PhoneModel::query()->where('is_active', true)->exists()) {
            $this->error('No active catalog models are available. Load the normal catalog first, then run evaluation. No model accuracy was calculated.');

            return self::FAILURE;
        }
        $total = $modelCorrect = $priceCorrect = $rowsWithModel = $rowsWithPrice = 0;
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $lineNumber => $line) {
            $case = json_decode($line, true);
            if (! is_array($case) || ! isset($case['text'])) {
                $this->warn('Skipped malformed JSONL line '.($lineNumber + 1));

                continue;
            }
            $items = $registry->make($parserModel)->parse((string) $case['text'])['items'];
            $row = $items[0] ?? [];
            $total++;
            if (isset($case['expected_model'])) {
                $rowsWithModel++;
                $actual = mb_strtolower(trim((string) ($row['model_name'] ?? '')));
                $expected = mb_strtolower(trim((string) $case['expected_model']));
                $modelCorrect += (int) ($actual === $expected);
            }
            if (isset($case['expected_price'])) {
                $rowsWithPrice++;
                $priceCorrect += (int) ((int) ($row['price'] ?? 0) === (int) $case['expected_price']);
            }
        }
        $this->table(['Metric', 'Correct', 'Cases', 'Exact match'], [
            ['Model', $modelCorrect, $rowsWithModel, $rowsWithModel ? round(100 * $modelCorrect / $rowsWithModel, 1).'%' : 'n/a'],
            ['Price', $priceCorrect, $rowsWithPrice, $rowsWithPrice ? round(100 * $priceCorrect / $rowsWithPrice, 1).'%' : 'n/a'],
            ['Total samples', $total, $total, ''],
        ]);
        $this->comment('This is a small labeled sample score, not a population accuracy estimate. Review failed cases before changing thresholds.');

        return self::SUCCESS;
    }
}
