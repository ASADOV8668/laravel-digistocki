<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_price_messages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('channel_id');
            $table->string('channel_username', 128);
            $table->unsignedBigInteger('message_id');
            $table->timestamp('message_date');
            $table->longText('text');
            $table->string('status', 24)->default('new')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->json('listing_ids')->nullable();
            $table->timestamps();
            $table->unique(['channel_id', 'message_id'], 'telegram_price_channel_message_unique');
            $table->index(['channel_username', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_price_messages');
    }
};
