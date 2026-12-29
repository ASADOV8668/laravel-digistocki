<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_channel_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_channel_post_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 80);
            $table->text('details')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['store_channel_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('store_channel_reports') && DB::table('store_channel_reports')->exists()) {
            throw new RuntimeException('Rollback stopped because store channel reports contain data.');
        }

        Schema::dropIfExists('store_channel_reports');
    }
};
