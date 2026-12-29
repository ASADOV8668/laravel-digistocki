<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = [
        'store_channel_group_messages',
        'store_channel_group_memberships',
        'store_channel_groups',
        'store_channel_views',
    ];

    public function up(): void
    {
        Schema::create('store_channel_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_channel_id')->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->text('rules')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(false)->index();
            $table->timestamps();
            $table->foreign('store_channel_id', 'scg_channel_fk')->references('id')->on('store_channels')->cascadeOnDelete();
        });

        Schema::create('store_channel_group_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_channel_group_id');
            $table->foreignId('user_id');
            $table->boolean('notifications_muted')->default(false);
            $table->boolean('is_restricted')->default(false);
            $table->boolean('is_banned')->default(false);
            $table->timestamp('last_read_at')->nullable();
            $table->timestamps();
            $table->unique(['store_channel_group_id', 'user_id'], 'scgm_group_user_unique');
            $table->index(['user_id', 'updated_at'], 'scgm_user_updated_idx');
            $table->foreign('store_channel_group_id', 'scgm_group_fk')->references('id')->on('store_channel_groups')->cascadeOnDelete();
            $table->foreign('user_id', 'scgm_user_fk')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('store_channel_group_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_channel_group_id');
            $table->foreignId('user_id')->nullable();
            $table->text('body')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_pinned')->default(false)->index();
            $table->timestamps();
            $table->index(['store_channel_group_id', 'created_at'], 'scgmsg_group_created_idx');
            $table->foreign('store_channel_group_id', 'scgmsg_group_fk')->references('id')->on('store_channel_groups')->cascadeOnDelete();
            $table->foreign('user_id', 'scgmsg_user_fk')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('store_channel_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_channel_id');
            $table->char('viewer_key', 64);
            $table->date('viewed_on');
            $table->timestamps();
            $table->unique(['store_channel_id', 'viewer_key', 'viewed_on'], 'scv_daily_unique');
            $table->index(['store_channel_id', 'viewed_on'], 'scv_channel_date_idx');
            $table->foreign('store_channel_id', 'scv_channel_fk')->references('id')->on('store_channels')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Rollback stopped because {$table} contains data. Archive the group or view data before dropping these tables.");
            }
        }

        foreach ($this->tables as $table) {
            Schema::dropIfExists($table);
        }
    }
};
