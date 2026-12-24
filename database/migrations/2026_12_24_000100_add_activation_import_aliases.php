<?php

use App\Services\ListingImport\ActivationImportAliases;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        ActivationImportAliases::ensure();
    }

    public function down(): void
    {
        // Keep terms that may have been edited by an administrator.
    }
};
