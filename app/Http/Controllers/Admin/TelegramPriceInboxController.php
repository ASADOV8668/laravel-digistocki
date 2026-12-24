<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TelegramPriceMessage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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
        abort_unless(in_array($telegramPriceMessage->status, ['new', 'previewing'], true), 409);
        $validated = $request->validate(['seller' => ['required', 'integer', 'exists:users,id']]);
        $seller = User::query()->with('storefront')->findOrFail($validated['seller']);
        abort_unless($seller->isUser() && $seller->isSeller() && $seller->storefront?->approval_status === 'approved', 422);

        $telegramPriceMessage->update(['status' => 'previewing']);

        return redirect()->route('admin.listing-imports.test.create', [
            'seller' => $seller->id,
            'telegram_message' => $telegramPriceMessage->id,
        ]);
    }

    public function dismiss(Request $request, TelegramPriceMessage $telegramPriceMessage): RedirectResponse
    {
        abort_unless($request->user()->canAccessAdminArea('listing-imports'), 403);
        abort_unless(in_array($telegramPriceMessage->status, ['new', 'previewing'], true), 409);
        $telegramPriceMessage->update(['status' => 'dismissed', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

        return back()->with('status', 'پیام به سطل زباله منتقل شد.');
    }

    public function restore(Request $request, TelegramPriceMessage $telegramPriceMessage): RedirectResponse
    {
        abort_unless($request->user()->canAccessAdminArea('listing-imports'), 403);
        abort_unless($telegramPriceMessage->status === 'dismissed', 409);
        $telegramPriceMessage->update(['status' => 'new', 'reviewed_by' => null, 'reviewed_at' => null]);

        return redirect()->route('admin.listing-imports.automatic.index')->with('status', 'پیام به صف بررسی بازگردانده شد.');
    }

    public function destroy(Request $request, TelegramPriceMessage $telegramPriceMessage): RedirectResponse
    {
        abort_unless($request->user()->canAccessAdminArea('listing-imports'), 403);
        abort_unless($telegramPriceMessage->status === 'dismissed', 409);
        $telegramPriceMessage->delete();

        return redirect()->route('admin.listing-imports.automatic.index', ['status' => 'dismissed'])
            ->with('status', 'پیام برای همیشه حذف شد.');
    }

    private function normalizeChannel(string $channel): string
    {
        return strtolower(ltrim(trim($channel), '@'));
    }
}
