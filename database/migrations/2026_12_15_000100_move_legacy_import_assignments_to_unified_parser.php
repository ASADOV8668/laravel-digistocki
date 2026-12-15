<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_KEYS = ['at_kala', 'fratel', 'bamatel'];

    public function up(): void
    {
        $unifiedParser = DB::table('listing_import_parsers')
            ->where('key', 'unified_price_list')
            ->first(['id', 'is_active']);

        if ($unifiedParser === null || ! $unifiedParser->is_active) {
            throw new RuntimeException('The unified listing import parser must exist before legacy assignments can be moved.');
        }
        $unifiedParserId = $unifiedParser->id;

        if (! Schema::hasTable('listing_import_parser_reassignments')) {
            Schema::create('listing_import_parser_reassignments', function (Blueprint $table): void {
                $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
                $table->foreignId('previous_parser_id')->constrained('listing_import_parsers')->cascadeOnDelete();
                $table->timestamps();
            });
        }

        DB::transaction(function () use ($unifiedParserId): void {
            $legacyParserIds = DB::table('listing_import_parsers')
                ->whereIn('key', self::LEGACY_KEYS)
                ->pluck('id');

            if ($legacyParserIds->isNotEmpty()) {
                $now = now();
                $assignments = DB::table('users')
                    ->whereIn('listing_import_parser_id', $legacyParserIds)
                    ->get(['id', 'listing_import_parser_id'])
                    ->map(fn (object $user): array => [
                        'user_id' => $user->id,
                        'previous_parser_id' => $user->listing_import_parser_id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])
                    ->all();

                if ($assignments !== []) {
                    DB::table('listing_import_parser_reassignments')->insertOrIgnore($assignments);
                    DB::table('users')
                        ->whereIn('listing_import_parser_id', $legacyParserIds)
                        ->update(['listing_import_parser_id' => $unifiedParserId]);
                }

                DB::table('listing_import_parsers')
                    ->whereIn('id', $legacyParserIds)
                    ->update(['is_active' => false, 'updated_at' => $now]);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('listing_import_parser_reassignments')) {
            return;
        }

        $unifiedParserId = DB::table('listing_import_parsers')
            ->where('key', 'unified_price_list')
            ->value('id');

        DB::transaction(function () use ($unifiedParserId): void {
            $assignments = DB::table('listing_import_parser_reassignments')->get();
            foreach ($assignments as $assignment) {
                $query = DB::table('users')->where('id', $assignment->user_id);
                if ($unifiedParserId !== null) {
                    $query->where('listing_import_parser_id', $unifiedParserId);
                }
                $query->update(['listing_import_parser_id' => $assignment->previous_parser_id]);
            }

            DB::table('listing_import_parsers')
                ->whereIn('key', self::LEGACY_KEYS)
                ->update(['is_active' => true, 'updated_at' => now()]);
        });

        Schema::dropIfExists('listing_import_parser_reassignments');
    }
};
