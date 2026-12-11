<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('search_analytics_events')) {
            return;
        }

        Schema::create('search_analytics_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('search_id')->nullable()->index();
            $table->string('event_name', 32)->index();
            $table->string('query', 150)->nullable();
            $table->string('normalized_query', 150)->nullable()->index();
            $table->unsignedInteger('result_count')->nullable();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('phone_model_id')->nullable()->constrained('phone_models')->nullOnDelete();
            $table->foreignId('matched_alias_id')->nullable()->constrained('search_aliases')->nullOnDelete();
            $table->foreignId('matched_synonym_id')->nullable()->constrained('search_synonyms')->nullOnDelete();
            $table->unsignedBigInteger('province_id')->nullable()->index();
            $table->unsignedBigInteger('city_id')->nullable()->index();
            $table->char('visitor_hash', 64)->nullable()->index();
            $table->string('device_type', 12)->nullable()->index();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['event_name', 'created_at'], 'search_analytics_event_date');
            $table->index(['province_id', 'city_id', 'created_at'], 'search_analytics_location_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_analytics_events');
    }
};
