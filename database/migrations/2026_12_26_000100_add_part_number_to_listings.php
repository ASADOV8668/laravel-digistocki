<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->string('part_number', 80)->nullable();
        });

        DB::table('listings')->whereNotNull('description')->orderBy('id')->chunkById(500, function ($listings): void {
            foreach ($listings as $listing) {
                if (preg_match('/پارت\s*نامبر\s*[:：]\s*([a-z0-9][a-z0-9\/-]{0,78})/iu', $listing->description, $match)) {
                    DB::table('listings')->where('id', $listing->id)->update(['part_number' => $match[1]]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn('part_number'));
    }
};
