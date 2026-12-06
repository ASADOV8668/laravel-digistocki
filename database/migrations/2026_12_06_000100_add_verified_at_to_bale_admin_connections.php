<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bale_admin_connections', 'verified_at')) {
            Schema::table('bale_admin_connections', function (Blueprint $table) {
                $table->timestamp('verified_at')->nullable()->after('code_expires_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bale_admin_connections', 'verified_at')) {
            Schema::table('bale_admin_connections', function (Blueprint $table) {
                $table->dropColumn('verified_at');
            });
        }
    }
};
