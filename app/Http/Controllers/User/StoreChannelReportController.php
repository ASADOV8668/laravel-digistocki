<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\StoreChannel;
use App\Models\StoreChannelPost;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StoreChannelReportController extends Controller
{
    public function store(Request $request, StoreChannel $channel, ?StoreChannelPost $post = null): RedirectResponse
    {
        abort_unless(config('store_channels.enabled'), 404);
        $this->authorize('view', $channel);
        if ($post) {
            abort_unless($post->store_channel_id === $channel->id, 404);
        }
        $data = $request->validate([
            'reason' => ['required', Rule::in(['spam', 'fraud', 'unsafe', 'copyright', 'other'])],
            'details' => ['nullable', 'string', 'max:1500'],
        ]);
        $duplicate = $channel->reports()->where('reporter_id', $request->user()->id)
            ->where('store_channel_post_id', $post?->id)->where('status', 'pending')->exists();
        abort_if($duplicate, 409, 'گزارش مشابه شما در حال بررسی است.');
        $channel->reports()->create([
            'store_channel_post_id' => $post?->id, 'reporter_id' => $request->user()->id,
            'reason' => $data['reason'], 'details' => $data['details'] ?? null,
        ]);

        return back()->with('status', 'گزارش شما برای بررسی ثبت شد.');
    }
}
