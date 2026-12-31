<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table): void {
            $table->dropForeign(['listing_id']);
            $table->foreignId('listing_id')->nullable()->change();
            $table->foreign('listing_id')->references('id')->on('listings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('chat_conversations')->whereNull('listing_id')->exists()) {
            throw new RuntimeException('Chat conversations without a listing exist. Reassign or archive them before rolling back this migration.');
        }

        Schema::table('chat_conversations', function (Blueprint $table): void {
            $table->dropForeign(['listing_id']);
            $table->foreignId('listing_id')->nullable(false)->change();
            $table->foreign('listing_id')->references('id')->on('listings')->cascadeOnDelete();
        });
    }
};
