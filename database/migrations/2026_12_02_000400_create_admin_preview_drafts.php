<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_preview_drafts', function (Blueprint $table) {
            $table->id();
            $table->uuid('reference')->unique();
            $table->string('section', 40)->index();
            $table->string('title', 160);
            $table->json('payload');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('admin_preview_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draft_id')->constrained('admin_preview_drafts')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('title', 160);
            $table->json('payload');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 1000);
            $table->timestamp('created_at');
            $table->unique(['draft_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_preview_revisions');
        Schema::dropIfExists('admin_preview_drafts');
    }
};
