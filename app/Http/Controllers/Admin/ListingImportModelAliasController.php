<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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

        return view('admin.listing-import-model-aliases.index', compact('aliases', 'models'));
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

    private function normalize(string $alias): string
    {
        return Str::lower(PersianSearch::normalize($alias));
    }
}
