<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_import_model_aliases', function (Blueprint $table): void {
            $table->id();
            $table->string('alias', 80);
            $table->string('normalized_alias', 120)->unique();
            $table->foreignId('phone_model_id')->constrained('phone_models')->cascadeOnDelete();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['phone_model_id', 'is_active']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('listing_import_model_aliases') && DB::table('listing_import_model_aliases')->exists()) {
            throw new RuntimeException('Approved model aliases exist. Export them before rolling back this migration.');
        }

        Schema::dropIfExists('listing_import_model_aliases');
    }
};
