<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('support_operator')->default(false)->index();
        });

        Schema::create('support_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->unsignedBigInteger('target_id');
            $table->json('details');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_audit_logs');
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['support_operator']);
            $table->dropColumn('support_operator');
        });
    }
};
