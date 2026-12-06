<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ListingRejectionReason;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ListingRejectionReasonController extends Controller
{
    public function index()
    {
        $reasons = ListingRejectionReason::withCount('decisions')->orderBy('position')->orderBy('id')->paginate(25);

        return view('admin.listings.rejection-reasons', compact('reasons'));
    }

    public function store(Request $request)
    {
        $this->save($request, new ListingRejectionReason);

        return back()->with('status', 'دلیل آماده اضافه شد.');
    }

    public function update(Request $request, ListingRejectionReason $reason)
    {
        $this->save($request, $reason);

        return back()->with('status', 'دلیل آماده به‌روزرسانی شد.');
    }

    public function destroy(ListingRejectionReason $reason)
    {
        DB::transaction(function () use ($reason) {
            $reason = ListingRejectionReason::query()->lockForUpdate()->findOrFail($reason->id);
            if ($reason->decisions()->exists()) {
                throw ValidationException::withMessages(['reason' => 'این دلیل سابقهٔ استفاده دارد و می‌توانید آن را غیرفعال کنید.']);
            }
            $reason->delete();
        }, 3);

        return back()->with('status', 'دلیل آماده حذف شد.');
    }

    private function save(Request $request, ListingRejectionReason $reason): void
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255', Rule::unique('listing_rejection_reasons')->ignore($reason->id)],
            'position' => 'required|integer|min:0|max:1000000',
            'active' => 'required|boolean',
        ]);

        $reason->fill($data)->save();
    }
}
