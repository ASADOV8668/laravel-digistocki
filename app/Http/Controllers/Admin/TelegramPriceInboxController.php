<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TelegramPriceMessage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TelegramPriceInboxController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->canAccessAdminArea('listing-imports'), 403);
        $status = $request->query('status', 'all');
        abort_unless(is_string($status) && in_array($status, ['all', 'new', 'previewing', 'imported', 'dismissed'], true), 422);
        $messages = TelegramPriceMessage::query()
            ->when($request->filled('channel'), fn ($query) => $query->where('channel_username', $request->string('channel')->lower()->toString()))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status),
                fn ($query) => $query->whereIn('status', ['new', 'previewing']))
            ->orderByDesc('message_date')->paginate(30)->withQueryString();
        $channels = TelegramPriceMessage::query()->select('channel_username')->distinct()->orderBy('channel_username')->pluck('channel_username');
        $sellers = User::query()->with('storefront')->where('role', 'user')
            ->whereHas('storefront', fn ($query) => $query->where('approval_status', 'approved'))
            ->orderBy('name')->get();
        $defaultSellerByChannel = $sellers
            ->filter(fn (User $seller) => filled($seller->storefront?->telegram_channel))
            ->groupBy(fn (User $seller) => $this->normalizeChannel($seller->storefront->telegram_channel))
            ->filter(fn ($matches) => $matches->count() === 1)
            ->map(fn ($matches) => $matches->first()->id);

        return view('admin.telegram-price-inbox.index', compact('messages', 'channels', 'sellers', 'defaultSellerByChannel', 'status'));
    }

    public function preview(Request $request, TelegramPriceMessage $telegramPriceMessage): RedirectResponse
    {
        abort_unless($request->user()->canAccessAdminArea('listing-imports'), 403);
        if (! in_array($telegramPriceMessage->status, ['new', 'previewing'], true)) {
            $status = $telegramPriceMessage->status === 'dismissed' ? 'dismissed' : 'imported';
            $notice = $telegramPriceMessage->status === 'dismissed'
                ? 'این پیام در سطل زباله است. ابتدا آن را بازیابی کنید و سپس دوباره پیش‌نمایش بسازید.'
                : 'این پیام قبلاً به مرحلهٔ بررسی آگهی فرستاده شده و دوباره قابل ایمپورت نیست.';

            return redirect()->route('admin.listing-imports.automatic.index', ['status' => $status])->with('status', $notice);
        }
        $validated = $request->validate(['seller' => ['required', 'integer', 'exists:users,id']]);
        $seller = User::query()->with('storefront')->findOrFail($validated['seller']);
        abort_unless($seller->isUser() && $seller->isSeller() && $seller->storefront?->approval_status === 'approved', 422);

        $telegramPriceMessage->update(['status' => 'previewing']);

        return redirect()->route('admin.listing-imports.test.create', [
            'seller' => $seller->id,
            'telegram_message' => $telegramPriceMessage->id,
        ]);
    }

    public function video(Request $request, TelegramPriceMessage $telegramPriceMessage): BinaryFileResponse
    {
        abort_unless($request->user()->canAccessAdminArea('listing-imports'), 403);
        abort_unless($telegramPriceMessage->video_path, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($telegramPriceMessage->video_path), 404);

        $mime = in_array($telegramPriceMessage->video_mime_type, ['video/mp4', 'video/quicktime', 'video/webm', 'video/x-m4v'], true)
            ? $telegramPriceMessage->video_mime_type
            : 'application/octet-stream';

        $response = response()->file($disk->path($telegramPriceMessage->video_path), [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="telegram-video-'.(int) $telegramPriceMessage->message_id.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->setMaxAge(0);
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    public function media(Request $request, TelegramPriceMessage $telegramPriceMessage, int $mediaIndex): BinaryFileResponse
    {
        abort_unless($request->user()->canAccessAdminArea('listing-imports'), 403);
        $item = $telegramPriceMessage->reviewMediaItems()[$mediaIndex] ?? abort(404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($item['path']), 404);
        abort_unless(in_array($item['mime_type'], [
            'image/jpeg', 'image/png', 'image/webp', 'image/gif',
            'video/mp4', 'video/quicktime', 'video/webm', 'video/x-m4v',
        ], true), 415);

        $response = response()->file($disk->path($item['path']), [
            'Content-Type' => $item['mime_type'],
            'Content-Disposition' => 'inline; filename="telegram-media-'.$telegramPriceMessage->message_id.'-'.$mediaIndex.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->setMaxAge(0);
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    public function dismiss(Request $request, TelegramPriceMessage $telegramPriceMessage): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->canAccessAdminArea('listing-imports'), 403);
        abort_unless(in_array($telegramPriceMessage->status, ['new', 'previewing'], true), 409);
        $telegramPriceMessage->update(['status' => 'dismissed', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

        $message = 'پیام به سطل زباله منتقل شد.';

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('status', $message);
    }

    public function restore(Request $request, TelegramPriceMessage $telegramPriceMessage): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->canAccessAdminArea('listing-imports'), 403);
        abort_unless($telegramPriceMessage->status === 'dismissed', 409);
        $telegramPriceMessage->update(['status' => 'new', 'reviewed_by' => null, 'reviewed_at' => null]);

        $message = 'پیام به صف بررسی بازگردانده شد.';

        return $request->expectsJson() ? response()->json(['message' => $message])
            : redirect()->route('admin.listing-imports.automatic.index')->with('status', $message);
    }

    public function destroy(Request $request, TelegramPriceMessage $telegramPriceMessage): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->canAccessAdminArea('listing-imports'), 403);
        abort_unless($telegramPriceMessage->status === 'dismissed', 409);
        $paths = collect($telegramPriceMessage->reviewMediaItems())->pluck('path')->all();
        if ($telegramPriceMessage->video_path) {
            $paths[] = $telegramPriceMessage->video_path;
        }
        Storage::disk('local')->delete(array_values(array_unique($paths)));
        $telegramPriceMessage->delete();

        $message = 'پیام برای همیشه حذف شد.';

        return $request->expectsJson() ? response()->json(['message' => $message])
            : redirect()->route('admin.listing-imports.automatic.index', ['status' => 'dismissed'])->with('status', $message);
    }

    private function normalizeChannel(string $channel): string
    {
        return strtolower(ltrim(trim($channel), '@'));
    }
}
