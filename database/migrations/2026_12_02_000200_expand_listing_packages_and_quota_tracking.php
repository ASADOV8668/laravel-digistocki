<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_packages', function (Blueprint $table): void {
            $table->string('code', 80)->nullable()->unique()->after('name');
            $table->text('description')->nullable()->after('code');
            $table->unsignedBigInteger('price_toman')->default(0)->after('duration_days');
            $table->unsignedBigInteger('sale_price_toman')->default(0)->after('price_toman');
            $table->string('package_type', 24)->default('quantity')->after('sale_price_toman');
            $table->text('allowed_categories')->nullable()->after('package_type');
            $table->text('advertising_features')->nullable()->after('allowed_categories');
            $table->boolean('is_active')->default(true)->after('advertising_features');
        });

        Schema::table('store_listing_packages', function (Blueprint $table): void {
            $table->unsignedInteger('consumed_publications')->default(0)->after('publication_quota');
            $table->string('status', 20)->default('active')->after('ends_at');
            $table->index(['seller_store_id', 'status', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::table('store_listing_packages', function (Blueprint $table): void {
            $table->dropIndex(['seller_store_id', 'status', 'ends_at']);
            $table->dropColumn(['consumed_publications', 'status']);
        });
        Schema::table('listing_packages', function (Blueprint $table): void {
            $table->dropUnique(['code']);
            $table->dropColumn(['code', 'description', 'price_toman', 'sale_price_toman', 'package_type', 'allowed_categories', 'advertising_features', 'is_active']);
        });
    }
};
