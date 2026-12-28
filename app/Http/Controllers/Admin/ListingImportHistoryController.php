<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ListingImportRun;
use App\Services\ListingImport\ListingImportRollbackService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class ListingImportHistoryController extends Controller
{
    public function index(Request $request): View
    {
        $runs = ListingImportRun::query()->with(['actor:id,name', 'seller:id,name', 'parser:id,title'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('seller'), fn ($query) => $query->where('seller_id', (int) $request->input('seller')))
            ->latest('id')->paginate(25)->withQueryString();

        return view('admin.listing-import-history.index', compact('runs'));
    }

    public function rollback(Request $request, ListingImportRun $run, ListingImportRollbackService $rollback): RedirectResponse
    {
        try {
            $rollback->rollback($run, (int) $request->user()->id);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('status', 'ایمپورت با کنترل تغییرات بعدی بازگردانده شد؛ آگهی‌های ساخته‌شده حذف نرم شدند و سابقه حفظ شد.');
    }
}
