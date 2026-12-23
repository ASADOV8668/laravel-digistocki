<?php

namespace App\Http\Controllers;

use App\Models\SellerStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramPriceChannelsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $configuredToken = (string) config('services.telegram_price_reader.token');
        $providedToken = (string) $request->bearerToken();
        abort_if($configuredToken === '', 503, 'Telegram import API is not configured.');
        abort_if($providedToken === '', 401);
        abort_unless(hash_equals($configuredToken, $providedToken), 401);

        $channels = SellerStore::query()
            ->where('approval_status', 'approved')
            ->where('is_enabled', true)
            ->where('is_admin_disabled', false)
            ->where('telegram_bot_authorized', true)
            ->whereNotNull('telegram_channel')
            ->orderBy('id')
            ->get(['id', 'telegram_channel'])
            ->map(static fn (SellerStore $store): array => [
                'store_id' => $store->id,
                'channel_username' => $store->telegram_channel,
            ])
            ->values();

        return response()->json(['channels' => $channels]);
    }
}
