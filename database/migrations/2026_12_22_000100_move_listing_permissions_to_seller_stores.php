<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_stores', function (Blueprint $table): void {
            $table->boolean('can_post_listings')->default(true);
            $table->foreignId('listing_import_parser_id')->nullable()->constrained('listing_import_parsers')->nullOnDelete();
        });

        DB::table('seller_stores')->select('id', 'user_id')->orderBy('id')->chunkById(200, function ($stores): void {
            foreach ($stores as $store) {
                $user = DB::table('users')->where('id', $store->user_id)->first(['can_post_listings', 'listing_import_parser_id']);
                if ($user) {
                    DB::table('seller_stores')->where('id', $store->id)->update([
                        'can_post_listings' => $user->can_post_listings,
                        'listing_import_parser_id' => $user->listing_import_parser_id,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        DB::table('seller_stores')->select('id', 'user_id', 'can_post_listings', 'listing_import_parser_id')->orderBy('id')->chunkById(200, function ($stores): void {
            foreach ($stores as $store) {
                DB::table('users')->where('id', $store->user_id)->update([
                    'can_post_listings' => $store->can_post_listings,
                    'listing_import_parser_id' => $store->listing_import_parser_id,
                ]);
            }
        });
        Schema::table('seller_stores', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('listing_import_parser_id');
            $table->dropColumn('can_post_listings');
        });
    }
};
