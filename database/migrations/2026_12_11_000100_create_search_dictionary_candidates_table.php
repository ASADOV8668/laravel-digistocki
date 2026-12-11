<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('search_dictionary_candidates')) {
            return;
        }

        Schema::create('search_dictionary_candidates', function (Blueprint $table): void {
            $table->id();
            $table->string('term', 150);
            $table->string('replacement', 150);
            $table->string('language', 12)->default('auto');
            $table->string('target_type', 30);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('phone_model_id')->nullable()->constrained('phone_models')->nullOnDelete();
            $table->foreignId('attribute_id')->nullable()->constrained()->nullOnDelete();
            $table->string('attribute_value', 150)->nullable();
            $table->char('term_hash', 64);
            $table->char('replacement_hash', 64);
            $table->char('target_hash', 64);
            $table->unsignedTinyInteger('confidence')->default(0);
            $table->unsignedInteger('search_count')->default(1);
            $table->unsignedInteger('result_count')->default(0);
            $table->string('status', 16)->default('pending')->index();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['term_hash', 'replacement_hash', 'target_hash'], 'search_dictionary_candidate_identity');
            $table->index(['status', 'search_count']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_dictionary_candidates');
    }
};
