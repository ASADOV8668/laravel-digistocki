<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_stores', function (Blueprint $table): void {
            $table->string('slug', 80)->nullable()->change();
            $table->string('requested_slug', 80)->nullable()->after('slug');
        });

        DB::table('seller_stores')->where('approval_status', 'rejected')->update([
            'requested_slug' => DB::raw('slug'), 'slug' => null, 'legacy_slug' => null,
        ]);
    }

    public function down(): void
    {
        if (DB::table('seller_stores')->whereNull('slug')->exists()) {
            throw new RuntimeException('Released storefront slugs must be resolved before rollback.');
        }
        Schema::table('seller_stores', function (Blueprint $table): void {
            $table->string('slug', 80)->nullable(false)->change();
            $table->dropColumn('requested_slug');
        });
    }
};
