<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('seller_stores')) {
            return;
        }

        Schema::table('seller_stores', function (Blueprint $table): void {
            if (! Schema::hasColumn('seller_stores', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('address');
            }
            if (! Schema::hasColumn('seller_stores', 'longitude')) {
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('seller_stores')) {
            return;
        }

        Schema::table('seller_stores', function (Blueprint $table): void {
            if (Schema::hasColumn('seller_stores', 'longitude')) {
                $table->dropColumn('longitude');
            }
            if (Schema::hasColumn('seller_stores', 'latitude')) {
                $table->dropColumn('latitude');
            }
        });
    }
};
