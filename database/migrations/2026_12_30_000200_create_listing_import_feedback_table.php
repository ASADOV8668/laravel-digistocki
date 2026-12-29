<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_import_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('listing_import_run_id')->nullable()->constrained('listing_import_runs')->nullOnDelete();
            $table->foreignId('phone_model_id')->constrained('phone_models')->cascadeOnDelete();
            $table->foreignId('approved_alias_id')->nullable()->constrained('listing_import_model_aliases')->nullOnDelete();
            $table->string('field_key', 32)->default('model');
            $table->string('source_phrase', 100);
            $table->string('status', 20)->default('pending')->index();
            $table->timestamps();
            $table->unique(['seller_id', 'phone_model_id', 'source_phrase'], 'lif_seller_model_phrase_uq');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('listing_import_feedback') && DB::table('listing_import_feedback')->exists()) {
            throw new RuntimeException('Listing import feedback exists. Archive it before rolling back this migration.');
        }

        Schema::dropIfExists('listing_import_feedback');
    }
};
