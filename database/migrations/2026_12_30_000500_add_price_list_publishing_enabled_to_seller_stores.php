<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_stores', function (Blueprint $table): void {
            $table->boolean('price_list_publishing_enabled')->default(false)->after('can_post_listings');
        });
    }

    public function down(): void
    {
        Schema::table('seller_stores', function (Blueprint $table): void {
            $table->dropColumn('price_list_publishing_enabled');
        });
    }
};
