<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Services\ReportRules;
use App\Support\PersianDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    use Concerns\InteractsWithAdminPagination;

    public function index(Request $request, ReportRules $reportRules)
    {
        $perPage = $this->adminPerPage($request);
        $perPageOptions = $this->adminPerPageOptions();
        $status = $request->input('status');
        $status = is_string($status) && array_key_exists($status, ReportRules::STATUSES) ? $status : null;
        $dateFrom = PersianDate::parseDate($request->input('date_from'));
        $dateTo = PersianDate::parseDate($request->input('date_to'));

        $reportStats = Report::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $reports = Report::with(['listing', 'user'])
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($dateFrom, fn ($query) => $query->where('created_at', '>=', $dateFrom->startOfDay()))
            ->when($dateTo, fn ($query) => $query->where('created_at', '<=', $dateTo->endOfDay()))
            ->latest()
            ->paginate($perPage)
            ->withQueryString();

        $reportStatusOptions = $reports->getCollection()
            ->mapWithKeys(fn (Report $report) => [$report->id => $reportRules->availableStatuses($report)])
            ->all();

        return view('admin.reports.index', compact('reports', 'reportStats', 'reportStatusOptions', 'perPageOptions'));
    }

    public function updateStatus(Request $request, Report $report, ReportRules $reportRules): RedirectResponse|JsonResponse
    {
        $validated = $request->validate(['status' => ['required', Rule::in(['pending', 'reviewed', 'resolved', 'rejected'])]]);

        $report = DB::transaction(function () use ($report, $reportRules, $validated) {
            $current = Report::query()->lockForUpdate()->findOrFail($report->id);
            abort_unless($reportRules->canTransition($current, $validated['status']), 422, 'این گزارش دیگر قابل تغییر نیست.');
            $current->update($validated);

            return $current;
        }, 3);

        $message = 'وضعیت گزارش به‌روزرسانی شد.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'status' => $report->status,
                'status_label' => ReportRules::STATUSES[$report->status] ?? $report->status,
                'terminal' => in_array($report->status, ['resolved', 'rejected'], true),
            ]);
        }

        return back()->with('status', $message);
    }
}
