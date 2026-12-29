<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = [
        'store_channel_post_listings',
        'store_channel_posts',
        'store_channel_managers',
        'store_channel_memberships',
        'store_channels',
    ];

    public function up(): void
    {
        Schema::create('store_channels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('seller_store_id')->unique()->constrained('seller_stores')->cascadeOnDelete();
            $table->string('slug', 80)->unique();
            $table->string('invite_code', 64)->nullable()->unique();
            $table->string('name', 120);
            $table->string('description', 1000)->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_public')->default(true)->index();
            $table->timestamps();
            $table->index(['is_public', 'is_active', 'id']);
        });

        Schema::create('store_channel_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('notifications_muted')->default(false);
            $table->timestamp('last_read_at')->nullable();
            $table->timestamps();
            $table->unique(['store_channel_id', 'user_id']);
            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('store_channel_managers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['store_channel_id', 'user_id']);
        });

        Schema::create('store_channel_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 32)->default('text')->index();
            $table->text('body')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_pinned')->default(false)->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();
            $table->index(['store_channel_id', 'published_at']);
        });

        Schema::create('store_channel_post_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_channel_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete();
            $table->string('listing_title', 255);
            $table->unsignedBigInteger('price_at_publish')->nullable();
            $table->boolean('price_on_request_at_publish')->default(false);
            $table->string('availability_at_publish', 32);
            $table->timestamps();
            $table->unique(['store_channel_post_id', 'listing_id'], 'channel_post_listing_unique');
            $table->index(['listing_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Rollback stopped because {$table} contains data. Archive the channel data before dropping these tables.");
            }
        }

        foreach ($this->tables as $table) {
            Schema::dropIfExists($table);
        }
    }
};
