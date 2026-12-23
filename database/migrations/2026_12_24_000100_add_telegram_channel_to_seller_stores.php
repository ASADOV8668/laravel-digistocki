<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_stores', function (Blueprint $table): void {
            $table->string('telegram_channel', 32)->nullable()->unique()->after('telegram_url');
        });
    }

    public function down(): void
    {
        Schema::table('seller_stores', function (Blueprint $table): void {
            $table->dropUnique(['telegram_channel']);
            $table->dropColumn('telegram_channel');
        });
    }
};
