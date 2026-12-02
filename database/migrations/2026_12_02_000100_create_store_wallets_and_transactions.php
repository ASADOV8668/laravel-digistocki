<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_wallets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('seller_store_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('balance_toman')->default(0);
            $table->timestamps();
        });

        Schema::create('store_wallet_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_wallet_id')->constrained('store_wallets')->restrictOnDelete();
            $table->uuid('reference')->unique();
            $table->string('type', 32);
            $table->unsignedBigInteger('amount_toman');
            $table->unsignedBigInteger('balance_before_toman');
            $table->unsignedBigInteger('balance_after_toman');
            $table->string('description', 500)->nullable();
            $table->nullableMorphs('source');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['store_wallet_id', 'created_at']);
            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_wallet_transactions');
        Schema::dropIfExists('store_wallets');
    }
};
