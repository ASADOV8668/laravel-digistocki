<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_KEYS = ['at_kala', 'bamatel', 'fratel'];

    public function up(): void
    {
        $unifiedId = DB::table('listing_import_parsers')->where('key', 'unified_price_list')->where('is_active', true)->value('id');
        if ($unifiedId === null) {
            throw new RuntimeException('An active unified import parser is required.');
        }

        if (! Schema::hasTable('retired_listing_import_parsers')) {
            Schema::create('retired_listing_import_parsers', function (Blueprint $table): void {
                $table->unsignedBigInteger('parser_id')->primary();
                $table->longText('snapshot');
            });
        }

        DB::transaction(function () use ($unifiedId): void {
            $hasUserParser = Schema::hasColumn('users', 'listing_import_parser_id');
            $hasStoreParser = Schema::hasColumn('seller_stores', 'listing_import_parser_id');
            $hasHistory = Schema::hasTable('listing_import_parser_reassignments');
            foreach (DB::table('listing_import_parsers')->whereIn('key', self::LEGACY_KEYS)->get() as $parser) {
                $snapshot = [
                    'parser' => (array) $parser,
                    'users' => $hasUserParser ? DB::table('users')->where('listing_import_parser_id', $parser->id)->pluck('id')->all() : [],
                    'stores' => $hasStoreParser ? DB::table('seller_stores')->where('listing_import_parser_id', $parser->id)->pluck('id')->all() : [],
                    'history' => $hasHistory ? DB::table('listing_import_parser_reassignments')->where('previous_parser_id', $parser->id)->get()->map(fn ($row) => (array) $row)->all() : [],
                ];
                DB::table('retired_listing_import_parsers')->insert(['parser_id' => $parser->id, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
                if ($hasUserParser) {
                    DB::table('users')->where('listing_import_parser_id', $parser->id)->update(['listing_import_parser_id' => $unifiedId]);
                }
                if ($hasStoreParser) {
                    DB::table('seller_stores')->where('listing_import_parser_id', $parser->id)->update(['listing_import_parser_id' => $unifiedId]);
                }
                DB::table('listing_import_parsers')->where('id', $parser->id)->delete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('retired_listing_import_parsers')) {
            return;
        }
        $unifiedId = DB::table('listing_import_parsers')->where('key', 'unified_price_list')->value('id');
        DB::transaction(function () use ($unifiedId): void {
            foreach (DB::table('retired_listing_import_parsers')->get() as $retired) {
                $snapshot = json_decode($retired->snapshot, true, 512, JSON_THROW_ON_ERROR);
                DB::table('listing_import_parsers')->insert($snapshot['parser']);
                if (Schema::hasColumn('users', 'listing_import_parser_id')) {
                    DB::table('users')->whereIn('id', $snapshot['users'])->where('listing_import_parser_id', $unifiedId)->update(['listing_import_parser_id' => $retired->parser_id]);
                }
                if (Schema::hasColumn('seller_stores', 'listing_import_parser_id')) {
                    DB::table('seller_stores')->whereIn('id', $snapshot['stores'])->where('listing_import_parser_id', $unifiedId)->update(['listing_import_parser_id' => $retired->parser_id]);
                }
                if (Schema::hasTable('listing_import_parser_reassignments')) {
                    foreach ($snapshot['history'] as $entry) {
                        if (DB::table('users')->where('id', $entry['user_id'])->exists()) {
                            DB::table('listing_import_parser_reassignments')->insertOrIgnore($entry);
                        }
                    }
                }
            }
        });
        Schema::drop('retired_listing_import_parsers');
    }
};
