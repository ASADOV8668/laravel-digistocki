<?php

namespace App\Http\Controllers;

use App\Models\SellerStore;
use App\Models\TelegramPriceMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramPriceMessageIngestController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $configuredToken = (string) config('services.telegram_price_reader.token');
        $providedToken = (string) $request->bearerToken();
        abort_if($configuredToken === '', 503, 'Telegram import API is not configured.');
        abort_if($providedToken === '', 401);
        abort_unless(hash_equals($configuredToken, $providedToken), 401);

        $validated = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:50'],
            'messages.*.channel_id' => ['required', 'integer', 'min:1'],
            'messages.*.channel_username' => ['required', 'string', 'max:128', 'regex:/\A[a-zA-Z0-9_]+\z/'],
            'messages.*.message_id' => ['required', 'integer', 'min:1'],
            'messages.*.date_utc' => ['required', 'date'],
            'messages.*.text' => ['required', 'string', 'min:1', 'max:200000'],
        ]);

        $registeredChannels = SellerStore::query()
            ->where('approval_status', 'approved')
            ->where('is_enabled', true)
            ->where('is_admin_disabled', false)
            ->whereNotNull('telegram_channel')
            ->pluck('telegram_channel')
            ->all();
        $allowedChannels = array_map('strtolower', array_unique(array_merge(
            (array) config('services.telegram_price_reader.channels', []),
            $registeredChannels,
        )));
        foreach ($validated['messages'] as $message) {
            abort_unless(in_array(strtolower(ltrim($message['channel_username'], '@')), $allowedChannels, true), 403, 'Telegram channel is not allowed.');
        }

        $created = 0;
        foreach ($validated['messages'] as $message) {
            $created += TelegramPriceMessage::query()->insertOrIgnore([
                'channel_id' => $message['channel_id'],
                'channel_username' => strtolower(ltrim($message['channel_username'], '@')),
                'message_id' => $message['message_id'],
                'message_date' => $message['date_utc'],
                'text' => $message['text'],
                'status' => 'new',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return response()->json(['accepted' => count($validated['messages']), 'created' => $created]);
    }
}
