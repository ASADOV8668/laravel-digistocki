<?php

namespace App\Http\Controllers;

use App\Models\SellerStore;
use App\Models\TelegramPriceMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TelegramPriceMessageIngestController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $configuredToken = (string) config('services.telegram_price_reader.token');
        $providedToken = (string) $request->bearerToken();
        abort_if($configuredToken === '', 503, 'Telegram import API is not configured.');
        abort_if($providedToken === '', 401);
        abort_unless(hash_equals($configuredToken, $providedToken), 401);

        $rawMessages = $request->input('messages');
        if (is_string($rawMessages)) {
            $rawMessages = json_decode($rawMessages, true);
            abort_unless(is_array($rawMessages), 422, 'Invalid messages payload.');
            $request->merge(['messages' => $rawMessages]);
        }
        $validated = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:50'],
            'messages.*.channel_id' => ['required', 'integer', 'min:1'],
            'messages.*.channel_username' => ['required', 'string', 'max:128', 'regex:/\A[a-zA-Z0-9_]+\z/'],
            'messages.*.message_id' => ['required', 'integer', 'min:1'],
            'messages.*.date_utc' => ['required', 'date'],
            'messages.*.text' => ['nullable', 'string', 'max:200000'],
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime,video/webm,video/x-m4v', 'max:51200'],
        ]);
        $video = $request->file('video');
        abort_if($video && count($validated['messages']) !== 1, 422, 'A video upload must contain exactly one message.');
        foreach ($validated['messages'] as $message) {
            abort_unless(filled($message['text'] ?? null) || $video, 422, 'A message must contain text or a video.');
        }

        $registeredChannels = SellerStore::query()
            ->where('approval_status', 'approved')
            ->where('is_enabled', true)
            ->where('is_admin_disabled', false)
            ->where('telegram_bot_authorized', true)
            ->whereNotNull('telegram_channel')
            ->pluck('telegram_channel')
            ->all();
        $allowedChannels = array_map('strtolower', array_unique($registeredChannels));
        foreach ($validated['messages'] as $message) {
            abort_unless(in_array(strtolower(ltrim($message['channel_username'], '@')), $allowedChannels, true), 403, 'Telegram channel is not allowed.');
        }

        $created = 0;
        foreach ($validated['messages'] as $message) {
            $videoPath = $video?->store('telegram-price-videos', 'local');
            $inserted = TelegramPriceMessage::query()->insertOrIgnore([
                'channel_id' => $message['channel_id'],
                'channel_username' => strtolower(ltrim($message['channel_username'], '@')),
                'message_id' => $message['message_id'],
                'message_date' => $message['date_utc'],
                'text' => $message['text'] ?? '',
                'video_path' => $videoPath,
                'video_original_name' => $video?->getClientOriginalName(),
                'video_mime_type' => $video?->getMimeType(),
                'video_size_bytes' => $video?->getSize(),
                'status' => 'new',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $created += $inserted;
            if ($inserted === 0 && $videoPath) {
                Storage::disk('local')->delete($videoPath);
            }
        }

        return response()->json(['accepted' => count($validated['messages']), 'created' => $created]);
    }
}
