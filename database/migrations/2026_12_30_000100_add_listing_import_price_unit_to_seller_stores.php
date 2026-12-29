<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('seller_stores', 'listing_import_price_unit')) {
            Schema::table('seller_stores', function (Blueprint $table): void {
                $table->string('listing_import_price_unit', 24)->nullable()->after('listing_import_parser_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('seller_stores', 'listing_import_price_unit')
            && DB::table('seller_stores')->whereNotNull('listing_import_price_unit')->exists()) {
            throw new RuntimeException('Store price-unit settings exist. Clear or archive them before rolling back this migration.');
        }

        Schema::table('seller_stores', function (Blueprint $table): void {
            if (Schema::hasColumn('seller_stores', 'listing_import_price_unit')) {
                $table->dropColumn('listing_import_price_unit');
            }
        });
    }
};
