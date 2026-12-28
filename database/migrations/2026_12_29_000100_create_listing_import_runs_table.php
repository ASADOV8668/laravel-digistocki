<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_import_runs', function (Blueprint $table): void {
            $table->id();
            $table->char('token', 32)->unique();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('seller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('listing_import_parser_id')->nullable()->constrained('listing_import_parsers')->nullOnDelete();
            $table->foreignId('telegram_price_message_id')->nullable()->constrained('telegram_price_messages')->nullOnDelete();
            $table->string('source', 32)->default('manual');
            $table->string('status', 24)->default('previewed')->index();
            $table->longText('original_text');
            $table->json('parsed_rows');
            $table->json('result_rows')->nullable();
            $table->json('listing_ids')->nullable();
            $table->json('created_listing_snapshots')->nullable();
            $table->json('changed_listing_snapshots')->nullable();
            $table->unsignedInteger('detected_count')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->string('failure_type')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('rolled_back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rolled_back_at')->nullable();
            $table->timestamps();
            $table->index(['seller_id', 'created_at']);
            $table->index(['source', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('listing_import_runs') && DB::table('listing_import_runs')->exists()) {
            throw new RuntimeException('Listing import history contains data. Archive it before rolling back this migration.');
        }

        Schema::dropIfExists('listing_import_runs');
    }
};
