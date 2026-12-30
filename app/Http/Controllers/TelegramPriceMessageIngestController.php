<?php

namespace App\Http\Controllers;

use App\Models\SellerStore;
use App\Models\TelegramPriceMessage;
use App\Services\TelegramMediaOptimizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class TelegramPriceMessageIngestController extends Controller
{
    public function __invoke(Request $request, TelegramMediaOptimizer $mediaOptimizer): JsonResponse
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
            'media' => ['nullable', 'array', 'max:10'],
            'media.*' => ['file', 'mimetypes:image/jpeg,image/png,image/webp,image/gif,video/mp4,video/quicktime,video/webm,video/x-m4v', 'max:51200'],
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime,video/webm,video/x-m4v', 'max:51200'],
        ]);
        $uploads = $request->file('media', []);
        $uploads = is_array($uploads) ? array_values($uploads) : [$uploads];
        if ($request->hasFile('video')) {
            $uploads[] = $request->file('video');
        }
        abort_if($uploads !== [] && count($validated['messages']) !== 1, 422, 'Media uploads must contain exactly one message.');
        $totalBytes = 0;
        foreach ($uploads as $file) {
            $totalBytes += (int) $file->getSize();
            abort_if(str_starts_with((string) $file->getMimeType(), 'image/') && $file->getSize() > 10 * 1024 * 1024, 422, 'Each image must be 10 MB or smaller.');
        }
        abort_if($totalBytes > 50 * 1024 * 1024, 422, 'Combined media must be 50 MB or smaller.');
        foreach ($validated['messages'] as $message) {
            abort_unless(filled($message['text'] ?? null) || $uploads !== [], 422, 'A message must contain text or media.');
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
        $mediaStored = 0;
        $mediaBackfilled = 0;
        $mediaCompressed = 0;
        $mediaOriginalBytes = 0;
        $mediaStoredBytes = 0;
        foreach ($validated['messages'] as $message) {
            $mediaItems = [];
            try {
                foreach ($uploads as $file) {
                    $mediaItems[] = $mediaOptimizer->storeForReview($file);
                }
            } catch (Throwable $exception) {
                Storage::disk('local')->delete(array_column($mediaItems, 'path'));
                throw $exception;
            }
            $firstVideo = collect($mediaItems)->first(fn (array $item): bool => str_starts_with($item['mime_type'], 'video/'));
            $mediaJson = $mediaItems === [] ? null : json_encode($mediaItems, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            try {
                $mediaResult = DB::transaction(function () use ($message, $mediaItems, $firstVideo, $mediaJson): array {
                    $inserted = TelegramPriceMessage::query()->insertOrIgnore([
                        'channel_id' => $message['channel_id'],
                        'channel_username' => strtolower(ltrim($message['channel_username'], '@')),
                        'message_id' => $message['message_id'],
                        'message_date' => $message['date_utc'],
                        'text' => $message['text'] ?? '',
                        'video_path' => $firstVideo['path'] ?? null,
                        'video_original_name' => $firstVideo['name'] ?? null,
                        'video_mime_type' => $firstVideo['mime_type'] ?? null,
                        'video_size_bytes' => $firstVideo['size_bytes'] ?? null,
                        'media_items' => $mediaJson,
                        'status' => 'new',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    if ($inserted === 1) {
                        return ['created' => true, 'backfilled' => false, 'keep_uploads' => $mediaItems !== []];
                    }

                    $existing = TelegramPriceMessage::query()
                        ->where('channel_id', $message['channel_id'])
                        ->where('message_id', $message['message_id'])
                        ->lockForUpdate()
                        ->first();
                    $disk = Storage::disk('local');
                    $existingMedia = $existing?->reviewMediaItems() ?? [];
                    $existingMediaComplete = $existingMedia !== []
                        && collect($existingMedia)->every(fn (array $item): bool => $disk->exists($item['path']));

                    if ($existing && $mediaItems !== [] && ! $existingMediaComplete) {
                        $existing->forceFill([
                            'video_path' => $firstVideo['path'] ?? null,
                            'video_original_name' => $firstVideo['name'] ?? null,
                            'video_mime_type' => $firstVideo['mime_type'] ?? null,
                            'video_size_bytes' => $firstVideo['size_bytes'] ?? null,
                            'media_items' => $mediaItems,
                        ])->save();

                        return ['created' => false, 'backfilled' => true, 'keep_uploads' => true];
                    }

                    return ['created' => false, 'backfilled' => false, 'keep_uploads' => false];
                });
            } catch (Throwable $exception) {
                if ($mediaItems !== []) {
                    Storage::disk('local')->delete(array_column($mediaItems, 'path'));
                }
                throw $exception;
            }

            $created += (int) $mediaResult['created'];
            $mediaBackfilled += (int) $mediaResult['backfilled'];
            if ($mediaResult['keep_uploads']) {
                $mediaStored += count($mediaItems);
                $mediaCompressed += collect($mediaItems)->where('compression_status', 'compressed')->count();
                $mediaOriginalBytes += (int) collect($mediaItems)->sum('original_size_bytes');
                $mediaStoredBytes += (int) collect($mediaItems)->sum('size_bytes');
            } elseif ($mediaItems !== []) {
                Storage::disk('local')->delete(array_column($mediaItems, 'path'));
            }
        }

        return response()->json([
            'accepted' => count($validated['messages']),
            'created' => $created,
            'media_received' => count($uploads),
            'media_stored' => $mediaStored,
            'media_backfilled' => $mediaBackfilled,
            'media_compressed' => $mediaCompressed,
            'media_original_bytes' => $mediaOriginalBytes,
            'media_stored_bytes' => $mediaStoredBytes,
        ], 200, [
            // A proxy can replace or strip a response body while preserving HTTP 200.
            // This route-specific acknowledgment lets the reader confirm persistence
            // without treating an unrelated 200 page as successful delivery.
            'X-DigiStocki-Ingest-Ack' => 'v1; accepted='.count($validated['messages']),
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
