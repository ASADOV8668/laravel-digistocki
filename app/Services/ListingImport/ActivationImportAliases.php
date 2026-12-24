<?php

namespace App\Services\ListingImport;

use App\Models\ListingImportTerm;
use Illuminate\Support\Facades\DB;

final class ActivationImportAliases
{
    public static function ensure(): void
    {
        $attribute = DB::table('attributes')->where('slug', 'activation_status')->first()
            ?? DB::table('attributes')->where('name', 'like', '%ACT/NOT%')->where('is_active', true)->first();
        if (! $attribute) {
            return;
        }

        $options = json_decode($attribute->options ?? '[]', true) ?: [];
        $aliases = [
            'active' => ['A', 'ACT', 'Active', 'اکت', 'اکتیو'],
            'notact' => ['NOT', 'NAT', 'NotACT', 'Not Active', 'نات اکتیو', 'نات اکت'],
        ];
        foreach ($options as $option) {
            $key = match (mb_strtolower(trim($option))) {
                'active', 'act', 'اکتیو' => 'active',
                'notact', 'not active', 'نات اکتیو' => 'notact',
                default => null,
            };
            foreach ($aliases[$key] ?? [] as $source) {
                // Never overwrite an administrator's existing mapping.
                DB::table('listing_import_terms')->insertOrIgnore([
                    'emoji' => $source,
                    'source_hash' => ListingImportTerm::sourceHash($source),
                    'meaning' => $option,
                    'attribute_id' => $attribute->id,
                    'attribute_value' => $option,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
