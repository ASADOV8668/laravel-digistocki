<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->where('name', 'فرشید نعمتی')
            ->update(['role' => 'super_admin']);

        DB::table('users')
            ->where('name', 'امیر محمد اسدالهی حیدری')
            ->update(['role' => 'technical_admin']);
    }

    public function down(): void
    {
        DB::table('users')
            ->where('name', 'فرشید نعمتی')
            ->where('role', 'super_admin')
            ->update(['role' => 'admin']);

        DB::table('users')
            ->where('name', 'امیر محمد اسدالهی حیدری')
            ->where('role', 'technical_admin')
            ->update(['role' => 'user']);
    }
};
