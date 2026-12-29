<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreChannel;
use App\Models\StoreChannelReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StoreChannelModerationController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(config('store_channels.enabled'), 404);
        $status = $request->query('status', 'pending');
        abort_unless(in_array($status, ['pending', 'reviewed', 'dismissed', 'all'], true), 404);
        $reports = StoreChannelReport::query()->with(['channel.storefront', 'post', 'reporter', 'reviewer'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->latest('id')->paginate(30)->withQueryString();
        $channels = StoreChannel::query()->with(['storefront', 'group'])->withCount('members')->latest('id')->paginate(30, ['*'], 'channels_page');

        return view('admin.store-channels.index', compact('reports', 'channels', 'status'));
    }

    public function reviewReport(Request $request, StoreChannelReport $report): RedirectResponse
    {
        abort_unless(config('store_channels.enabled'), 404);
        $data = $request->validate(['status' => ['required', Rule::in(['reviewed', 'dismissed'])]]);
        $report->update([
            'status' => $data['status'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
        ]);

        return back()->with('status', 'گزارش بررسی شد.');
    }

    public function toggleChannel(Request $request, StoreChannel $channel): RedirectResponse
    {
        abort_unless(config('store_channels.enabled'), 404);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $channel->update(['is_active' => (bool) $data['is_active']]);

        return back()->with('status', $channel->is_active ? 'کانال فعال شد.' : 'کانال برای بررسی غیرفعال شد.');
    }
}
