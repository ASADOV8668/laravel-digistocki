<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ListingImportFeedback;
use App\Models\ListingImportModelAlias;
use App\Models\PhoneModel;
use App\Support\PersianSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ListingImportModelAliasController extends Controller
{
    public function index(): View
    {
        $aliases = ListingImportModelAlias::query()->with('phoneModel.brand')->latest()->paginate(30);
        $models = PhoneModel::query()->where('is_active', true)->with('brand')->orderBy('name_en')->get();
        $feedback = ListingImportFeedback::query()->where('status', 'pending')->with(['seller:id,name', 'phoneModel.brand'])->latest()->limit(100)->get();

        return view('admin.listing-import-model-aliases.index', compact('aliases', 'models', 'feedback'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'alias' => ['required', 'string', 'min:2', 'max:80'],
            'phone_model_id' => ['required', 'integer', Rule::exists('phone_models', 'id')->where('is_active', true)],
        ]);
        $normalized = $this->normalize($validated['alias']);
        if (ListingImportModelAlias::query()->where('normalized_alias', $normalized)->exists()) {
            return back()->withErrors(['alias' => 'این نام یا شکل نرمال‌شدهٔ آن قبلاً ثبت شده است.'])->withInput();
        }

        ListingImportModelAlias::query()->create([
            'alias' => trim($validated['alias']),
            'normalized_alias' => $normalized,
            'phone_model_id' => (int) $validated['phone_model_id'],
            'created_by' => $request->user()->id,
            'approved_by' => $request->user()->id,
            'is_active' => true,
        ]);

        return back()->with('status', 'نام مستعار تأیید و فعال شد.');
    }

    public function update(Request $request, ListingImportModelAlias $alias): RedirectResponse
    {
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $alias->update(['is_active' => (bool) $validated['is_active']]);

        return back()->with('status', 'وضعیت نام مستعار به‌روزرسانی شد.');
    }

    public function destroy(ListingImportModelAlias $alias): RedirectResponse
    {
        $alias->delete();

        return back()->with('status', 'نام مستعار حذف شد.');
    }

    public function approveFeedback(Request $request, ListingImportFeedback $feedback): RedirectResponse
    {
        abort_unless($feedback->status === 'pending', 404);
        $alias = $this->normalize($feedback->source_phrase);
        $existing = ListingImportModelAlias::query()->where('normalized_alias', $alias)->first();
        if ($existing && $existing->phone_model_id !== $feedback->phone_model_id) {
            return back()->withErrors(['feedback' => 'این عبارت قبلاً به مدل دیگری متصل شده است؛ ابتدا Alias موجود را بررسی کنید.']);
        }

        $approvedAlias = $existing ?? ListingImportModelAlias::query()->create([
            'alias' => $feedback->source_phrase,
            'normalized_alias' => $alias,
            'phone_model_id' => $feedback->phone_model_id,
            'created_by' => $feedback->actor_id,
            'approved_by' => $request->user()->id,
            'is_active' => true,
        ]);
        $feedback->update(['status' => 'approved', 'approved_alias_id' => $approvedAlias->id]);

        return back()->with('status', 'پیشنهاد بازخورد تأیید شد و به Aliasهای فعال افزوده شد.');
    }

    public function rejectFeedback(ListingImportFeedback $feedback): RedirectResponse
    {
        abort_unless($feedback->status === 'pending', 404);
        $feedback->update(['status' => 'rejected']);

        return back()->with('status', 'پیشنهاد بازخورد رد شد و وارد تشخیص مدل نمی‌شود.');
    }

    private function normalize(string $alias): string
    {
        return Str::lower(PersianSearch::normalize($alias));
    }
}
