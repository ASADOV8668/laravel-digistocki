<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_price_messages', function (Blueprint $table): void {
            $table->json('media_items')->nullable();
        });

        Schema::create('listing_videos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['listing_id', 'media_id']);
            $table->index(['listing_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        $hasListingVideoLinks = Schema::hasTable('listing_videos')
            && DB::table('listing_videos')->exists();
        $hasTelegramMediaReferences = Schema::hasTable('telegram_price_messages')
            && Schema::hasColumn('telegram_price_messages', 'media_items')
            && DB::table('telegram_price_messages')->whereNotNull('media_items')->exists();

        if ($hasListingVideoLinks || $hasTelegramMediaReferences) {
            throw new RuntimeException(
                'This migration cannot be rolled back while Telegram media is in use. Preserve or migrate the media records before retrying.'
            );
        }

        Schema::dropIfExists('listing_videos');
        Schema::table('telegram_price_messages', function (Blueprint $table): void {
            $table->dropColumn('media_items');
        });
    }
};
