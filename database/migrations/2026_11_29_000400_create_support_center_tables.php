<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('support_categories')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('icon')->nullable();
            $table->string('audience', 12);
            $table->boolean('active');
            $table->unsignedInteger('position');
            $table->timestamps();
        });

        Schema::create('support_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('support_categories')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->longText('body');
            $table->string('cover')->nullable();
            $table->string('inline_image')->nullable();
            $table->string('attachment')->nullable();
            $table->string('video_url', 2048)->nullable();
            $table->string('audience', 12);
            $table->string('status', 16);
            $table->unsignedInteger('position');
            $table->unsignedBigInteger('views')->default(0);
            $table->timestamps();
            $table->index(['status', 'views']);
        });

        Schema::create('support_article_votes', function (Blueprint $table) {
            $table->foreignId('article_id')->constrained('support_articles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('helpful');
            $table->primary(['article_id', 'user_id']);
        });

        Schema::create('support_faqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('support_categories')->restrictOnDelete();
            $table->string('title');
            $table->mediumText('body');
            $table->string('audience', 12);
            $table->boolean('active');
            $table->unsignedInteger('position');
            $table->timestamps();
        });

        Schema::create('support_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('support_categories')->restrictOnDelete();
            $table->string('title');
            $table->mediumText('body');
            $table->timestamps();
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->uuid('reference')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('category_id')->constrained('support_categories')->restrictOnDelete();
            $table->string('subject');
            $table->string('title');
            $table->string('status', 24)->index();
            $table->timestamp('first_answered_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('support_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sender');
            $table->string('kind', 12);
            $table->mediumText('body');
            $table->string('attachment')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'kind', 'ticket_id']);
        });
    }

    public function down(): void
    {
        foreach (['support_ticket_messages', 'support_tickets', 'support_replies', 'support_faqs', 'support_article_votes', 'support_articles', 'support_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
