<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::create('discount_campaigns', function (Blueprint $table): void {
        $table->id(); $table->string('code', 80)->unique(); $table->string('title', 160);
        $table->string('discount_type', 16); $table->unsignedBigInteger('value'); $table->unsignedBigInteger('max_discount_toman')->nullable();
        $table->unsignedBigInteger('minimum_order_toman')->default(0); $table->dateTime('starts_at'); $table->dateTime('ends_at');
        $table->unsignedInteger('usage_limit')->nullable(); $table->unsignedInteger('used_count')->default(0); $table->unsignedInteger('per_store_limit')->nullable();
        $table->boolean('first_purchase_only')->default(false); $table->boolean('is_active')->default(true); $table->timestamps();
        $table->index(['is_active', 'starts_at', 'ends_at']);
    }); }
    public function down(): void { Schema::dropIfExists('discount_campaigns'); }
};
