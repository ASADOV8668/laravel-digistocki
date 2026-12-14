<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mobile_otps', function (Blueprint $table): void {
            $table->enum('purpose', ['login', 'register', 'password_reset'])->change();
        });
    }

    public function down(): void
    {
        // Keep password_reset available when rolling back application code so OTP history is never invalidated.
    }
};
