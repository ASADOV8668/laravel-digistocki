<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_channels', function (Blueprint $table): void {
            $table->boolean('auto_listing_updates')->default(false)->after('is_public');
        });

        Schema::create('store_channel_listing_announcements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_channel_id');
            $table->foreignId('listing_id')->nullable();
            $table->foreignId('store_channel_post_id')->nullable();
            $table->string('event_type', 32);
            $table->char('dedupe_key', 64)->unique();
            $table->timestamps();
            $table->index(['store_channel_id', 'created_at'], 'sca_channel_created_idx');
            $table->foreign('store_channel_id', 'sca_channel_fk')->references('id')->on('store_channels')->cascadeOnDelete();
            $table->foreign('listing_id', 'sca_listing_fk')->references('id')->on('listings')->nullOnDelete();
            $table->foreign('store_channel_post_id', 'sca_post_fk')->references('id')->on('store_channel_posts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('store_channel_listing_announcements') && DB::table('store_channel_listing_announcements')->exists()) {
            throw new RuntimeException('Rollback stopped because automatic channel announcements contain data.');
        }

        Schema::dropIfExists('store_channel_listing_announcements');
        if (Schema::hasColumn('store_channels', 'auto_listing_updates')) {
            Schema::table('store_channels', fn (Blueprint $table) => $table->dropColumn('auto_listing_updates'));
        }
    }
};
