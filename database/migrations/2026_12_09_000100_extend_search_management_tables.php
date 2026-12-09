<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('brand_listing_wizard_steps')) {
            Schema::table('brand_listing_wizard_steps', function (Blueprint $table): void {
                if (! Schema::hasColumn('brand_listing_wizard_steps', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('is_required')->index();
                }
                if (! Schema::hasColumn('brand_listing_wizard_steps', 'is_independent')) {
                    $table->boolean('is_independent')->default(false)->after('is_active')->index();
                }
                if (! Schema::hasColumn('brand_listing_wizard_steps', 'parent_step_id')) {
                    $table->unsignedBigInteger('parent_step_id')->nullable()->after('brand_id')->index();
                }
                if (! Schema::hasColumn('brand_listing_wizard_steps', 'next_action')) {
                    $table->string('next_action', 30)->default('continue')->after('display_type');
                }
                if (! Schema::hasColumn('brand_listing_wizard_steps', 'priority')) {
                    $table->unsignedSmallInteger('priority')->default(0)->after('sort_order')->index();
                }
            });
        }

        if (! Schema::hasTable('search_aliases')) {
            Schema::create('search_aliases', function (Blueprint $table): void {
                $table->id();
                $table->string('term', 150);
                $table->string('replacement', 150);
                $table->string('language', 12)->default('auto');
                $table->string('target_type', 30)->nullable();
                $table->unsignedBigInteger('target_id')->nullable();
                $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('phone_model_id')->nullable()->constrained('phone_models')->nullOnDelete();
                $table->foreignId('attribute_id')->nullable()->constrained('attributes')->nullOnDelete();
                $table->string('attribute_value', 150)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedSmallInteger('priority')->default(0)->index();
                $table->timestamps();
                $table->index(['term', 'is_active']);
            });
        }

        if (! Schema::hasTable('search_synonyms')) {
            Schema::create('search_synonyms', function (Blueprint $table): void {
                $table->id();
                $table->string('term', 150);
                $table->string('synonym', 150);
                $table->string('language', 12)->default('auto');
                $table->string('target_type', 30)->nullable();
                $table->unsignedBigInteger('target_id')->nullable();
                $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('phone_model_id')->nullable()->constrained('phone_models')->nullOnDelete();
                $table->foreignId('attribute_id')->nullable()->constrained('attributes')->nullOnDelete();
                $table->string('attribute_value', 150)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedSmallInteger('priority')->default(0)->index();
                $table->timestamps();
                $table->index(['term', 'is_active']);
            });
        }

        if (! Schema::hasTable('search_step_constraints')) {
            Schema::create('search_step_constraints', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('source_step_id')->constrained('brand_listing_wizard_steps')->cascadeOnDelete();
                $table->foreignId('target_step_id')->constrained('brand_listing_wizard_steps')->cascadeOnDelete();
                $table->string('source_value', 150)->nullable();
                $table->json('allowed_values')->nullable();
                $table->json('blocked_values')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
                $table->index(['source_step_id', 'target_step_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('search_step_constraints');
        Schema::dropIfExists('search_synonyms');
        Schema::dropIfExists('search_aliases');

        if (Schema::hasTable('brand_listing_wizard_steps')) {
            Schema::table('brand_listing_wizard_steps', function (Blueprint $table): void {
                foreach (['parent_step_id', 'is_active', 'is_independent', 'next_action', 'priority'] as $column) {
                    if (Schema::hasColumn('brand_listing_wizard_steps', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
