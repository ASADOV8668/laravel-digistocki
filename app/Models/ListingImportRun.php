<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingImportRun extends Model
{
    protected $fillable = [
        'token', 'actor_id', 'seller_id', 'listing_import_parser_id', 'telegram_price_message_id',
        'source', 'status', 'original_text', 'parsed_rows', 'result_rows', 'listing_ids',
        'created_listing_snapshots', 'changed_listing_snapshots', 'detected_count', 'created_count', 'updated_count',
        'failure_type', 'completed_at', 'rolled_back_by', 'rolled_back_at',
    ];

    protected function casts(): array
    {
        return [
            'parsed_rows' => 'array', 'result_rows' => 'array', 'listing_ids' => 'array',
            'created_listing_snapshots' => 'array', 'changed_listing_snapshots' => 'array',
            'completed_at' => 'datetime', 'rolled_back_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function parser(): BelongsTo
    {
        return $this->belongsTo(ListingImportParser::class, 'listing_import_parser_id');
    }

    public function telegramMessage(): BelongsTo
    {
        return $this->belongsTo(TelegramPriceMessage::class, 'telegram_price_message_id');
    }
}
