<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_lists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('seller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('store_id')->nullable()->constrained('seller_stores')->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->string('title', 160);
            $table->longText('original_text');
            $table->char('content_hash', 64)->index();
            $table->string('status', 20)->default('published')->index();
            $table->timestamp('published_at')->index();
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->index(['city_id', 'status', 'published_at']);
            $table->index(['store_id', 'status', 'published_at']);
        });

        Schema::create('price_list_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('phone_model_id')->nullable()->constrained('phone_models')->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->string('model_name', 180);
            $table->string('brand_name', 100)->nullable();
            $table->string('color', 100)->nullable();
            $table->string('storage', 32)->nullable();
            $table->string('ram', 32)->nullable();
            $table->unsignedTinyInteger('battery_health')->nullable();
            $table->string('condition', 24)->nullable();
            $table->unsignedBigInteger('price_toman')->nullable();
            $table->string('currency', 12)->default('toman');
            $table->boolean('price_unit_confirmed')->default(false);
            $table->boolean('availability')->nullable();
            $table->text('description')->nullable();
            $table->json('attributes')->nullable();
            $table->text('source_text')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['phone_model_id', 'storage', 'condition']);
            $table->index(['price_list_id', 'sort_order']);
        });

        // Immutable publication events keep the rolling quota after a seller hides a list.
        Schema::create('price_list_publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('seller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('price_list_id')->nullable()->constrained('price_lists')->nullOnDelete();
            $table->char('request_key', 64);
            $table->timestamp('published_at')->index();
            $table->timestamps();
            $table->unique(['seller_id', 'request_key']);
            $table->index(['seller_id', 'published_at']);
        });

        Schema::create('price_list_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 32);
            $table->string('details', 500)->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['price_list_id', 'reporter_id']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['price_list_reports', 'price_list_publications', 'price_list_items', 'price_lists'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Price-list data exists in '.$table.'. Export/archive it before rolling back this migration.');
            }
        }
        Schema::dropIfExists('price_list_reports');
        Schema::dropIfExists('price_list_publications');
        Schema::dropIfExists('price_list_items');
        Schema::dropIfExists('price_lists');
    }
};
