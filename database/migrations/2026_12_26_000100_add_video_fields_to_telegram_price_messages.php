<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_price_messages', function (Blueprint $table): void {
            $table->string('video_path')->nullable();
            $table->string('video_original_name')->nullable();
            $table->string('video_mime_type', 100)->nullable();
            $table->unsignedBigInteger('video_size_bytes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('telegram_price_messages', function (Blueprint $table): void {
            $table->dropColumn(['video_path', 'video_original_name', 'video_mime_type', 'video_size_bytes']);
        });
    }
};
