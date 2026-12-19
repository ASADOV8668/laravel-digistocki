<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('role', 'technical_admin')->update([
            'role' => 'user',
            'department_role' => 'technical',
        ]);
    }

    public function down(): void
    {
        // Existing technical department accounts cannot be distinguished safely.
    }
};
