<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\BrandListingWizardStep;
use App\Models\PhoneModel;
use App\Models\SearchAlias;
use App\Models\SearchDictionaryCandidate;
use App\Models\SearchStepConstraint;
use App\Models\SearchSynonym;
use App\Services\SystemOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class SearchManagementController extends Controller
{
    public function index(Request $request, SystemOptions $options)
    {
        $managementTablesReady = Schema::hasTable('search_aliases')
            && Schema::hasTable('search_synonyms')
            && Schema::hasTable('search_step_constraints');

        return view('admin.search.index', [
            'searchWizardEnabled' => $options->searchWizardEnabled(),
            'brands' => Brand::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_en']),
            'models' => PhoneModel::query()->where('is_active', true)->with('brand')->orderBy('name_fa')->get(['id', 'brand_id', 'name', 'name_fa', 'name_en']),
            'attributes' => Attribute::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug']),
            'steps' => BrandListingWizardStep::query()->with(['brand', 'attribute'])->orderBy('brand_id')->orderBy('sort_order')->get(),
            'aliases' => $managementTablesReady ? SearchAlias::query()->with(['brand', 'phoneModel', 'attribute'])->latest()->limit(50)->get() : collect(),
            'synonyms' => $managementTablesReady ? SearchSynonym::query()->with(['brand', 'phoneModel', 'attribute'])->latest()->limit(50)->get() : collect(),
            'constraints' => $managementTablesReady ? SearchStepConstraint::query()->with(['sourceStep.brand', 'sourceStep.attribute', 'targetStep.attribute'])->latest()->limit(50)->get() : collect(),
            'dictionaryCandidatesReady' => Schema::hasTable('search_dictionary_candidates'),
            'dictionaryCandidates' => Schema::hasTable('search_dictionary_candidates')
                ? SearchDictionaryCandidate::query()->with(['brand', 'phoneModel', 'attribute'])->where('status', 'pending')->orderByDesc('search_count')->orderByDesc('last_seen_at')->limit(100)->get()
                : collect(),
            'managementTablesReady' => $managementTablesReady,
        ]);
    }

    public function approveDictionaryCandidate(Request $request, SearchDictionaryCandidate $candidate): RedirectResponse
    {
        abort_unless(Schema::hasTable('search_dictionary_candidates') && Schema::hasTable('search_aliases'), 503, 'ساختار فرهنگ لغت خودکار هنوز روی این محیط فعال نشده است.');
        abort_unless($candidate->status === 'pending', 404);

        $validated = $request->validate([
            'term' => ['required', 'string', 'max:150'],
            'replacement' => ['required', 'string', 'max:150'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        DB::transaction(function () use ($candidate, $request, $validated): void {
            $aliasData = [
                'term' => trim($validated['term']),
                'replacement' => trim($validated['replacement']),
                'language' => $candidate->language,
                'target_type' => $candidate->target_type,
                'target_id' => $candidate->target_id,
                'brand_id' => $candidate->brand_id,
                'phone_model_id' => $candidate->phone_model_id,
                'attribute_id' => $candidate->attribute_id,
                'attribute_value' => $candidate->attribute_value,
                'is_active' => true,
                'priority' => (int) ($validated['priority'] ?? 50),
            ];
            SearchAlias::query()->updateOrCreate(
                collect($aliasData)->except(['is_active', 'priority'])->all(),
                collect($aliasData)->only(['is_active', 'priority'])->all(),
            );

            $candidate->update([
                'term' => $aliasData['term'],
                'replacement' => $aliasData['replacement'],
                'status' => 'approved',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);
        });

        return back()->with('status', 'پیشنهاد تأیید شد و به فرهنگ جستجو اضافه شد.');
    }

    public function rejectDictionaryCandidate(SearchDictionaryCandidate $candidate): RedirectResponse
    {
        abort_unless(Schema::hasTable('search_dictionary_candidates'), 503, 'ساختار فرهنگ لغت خودکار هنوز روی این محیط فعال نشده است.');
        abort_unless($candidate->status === 'pending', 404);
        $candidate->update(['status' => 'rejected']);

        return back()->with('status', 'پیشنهاد رد شد و دیگر در فهرست بررسی نمایش داده نمی‌شود.');
    }

    public function updateSettings(Request $request, SystemOptions $options): RedirectResponse
    {
        $validated = $request->validate(['search_wizard_enabled' => ['nullable', 'boolean']]);
        $options->set('search_wizard_enabled', (bool) ($validated['search_wizard_enabled'] ?? false), 'integer');

        return back()->with('status', 'تنظیمات جستجوی مرحله‌ای ذخیره شد.');
    }

    public function storeAlias(Request $request): RedirectResponse
    {
        abort_unless(Schema::hasTable('search_aliases'), 503, 'ساختار مدیریت جستجو هنوز روی این محیط فعال نشده است.');
        SearchAlias::create($this->termData($request, ['replacement' => ['required', 'string', 'max:150']]));

        return back()->with('status', 'نام جایگزین ثبت شد.');
    }

    public function updateAlias(Request $request, SearchAlias $alias): RedirectResponse
    {
        $alias->update($this->termData($request, ['replacement' => ['required', 'string', 'max:150']]));

        return back()->with('status', 'نام جایگزین به‌روزرسانی شد.');
    }

    public function destroyAlias(SearchAlias $alias): RedirectResponse
    {
        $alias->delete();

        return back()->with('status', 'نام جایگزین حذف شد.');
    }

    public function storeSynonym(Request $request): RedirectResponse
    {
        abort_unless(Schema::hasTable('search_synonyms'), 503, 'ساختار مدیریت جستجو هنوز روی این محیط فعال نشده است.');
        SearchSynonym::create($this->termData($request, ['synonym' => ['required', 'string', 'max:150']]));

        return back()->with('status', 'مترادف ثبت شد.');
    }

    public function updateSynonym(Request $request, SearchSynonym $synonym): RedirectResponse
    {
        $synonym->update($this->termData($request, ['synonym' => ['required', 'string', 'max:150']]));

        return back()->with('status', 'مترادف به‌روزرسانی شد.');
    }

    public function destroySynonym(SearchSynonym $synonym): RedirectResponse
    {
        $synonym->delete();

        return back()->with('status', 'مترادف حذف شد.');
    }

    public function storeConstraint(Request $request): RedirectResponse
    {
        abort_unless(Schema::hasTable('search_step_constraints'), 503, 'ساختار مدیریت جستجو هنوز روی این محیط فعال نشده است.');
        $validated = $request->validate([
            'source_step_id' => ['required', 'integer', 'exists:brand_listing_wizard_steps,id'],
            'target_step_id' => ['required', 'integer', 'exists:brand_listing_wizard_steps,id', 'different:source_step_id'],
            'source_value' => ['nullable', 'string', 'max:150'],
            'allowed_values' => ['nullable', 'string', 'max:5000'],
            'blocked_values' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->ensureStepsShareBrand((int) $validated['source_step_id'], (int) $validated['target_step_id']);
        SearchStepConstraint::create([
            'source_step_id' => $validated['source_step_id'],
            'target_step_id' => $validated['target_step_id'],
            'source_value' => $validated['source_value'] ?? null,
            'allowed_values' => $this->splitValues($validated['allowed_values'] ?? null),
            'blocked_values' => $this->splitValues($validated['blocked_values'] ?? null),
            'is_active' => true,
        ]);

        return back()->with('status', 'محدودیت بین ویژگی‌ها ثبت شد.');
    }

    public function destroyConstraint(SearchStepConstraint $constraint): RedirectResponse
    {
        $constraint->delete();

        return back()->with('status', 'محدودیت حذف شد.');
    }

    /** @param array<string, array<int, string>> $extra */
    private function termData(Request $request, array $extra): array
    {
        $validated = $request->validate(array_merge([
            'term' => ['required', 'string', 'max:150'],
            'language' => ['required', Rule::in(['auto', 'fa', 'en'])],
            'target_type' => ['nullable', Rule::in(['brand', 'model', 'attribute', 'attribute_value'])],
            'target_id' => ['nullable', 'integer', 'min:1'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'phone_model_id' => ['nullable', 'integer', 'exists:phone_models,id'],
            'attribute_id' => ['nullable', 'integer', 'exists:attributes,id'],
            'attribute_value' => ['nullable', 'string', 'max:150'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
        ], $extra));
        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);
        $validated['priority'] = (int) ($validated['priority'] ?? 0);

        return $validated;
    }

    private function ensureStepsShareBrand(int $sourceId, int $targetId): void
    {
        $steps = BrandListingWizardStep::query()->whereIn('id', [$sourceId, $targetId])->get(['id', 'brand_id']);
        abort_unless($steps->count() === 2 && $steps->pluck('brand_id')->unique()->count() === 1, 422, 'مراحل انتخاب‌شده باید متعلق به یک برند باشند.');
    }

    /** @return array<int, string>|null */
    private function splitValues(?string $values): ?array
    {
        $items = collect(preg_split('/[,،\r\n]+/u', (string) $values))
            ->map(fn (string $value): string => trim($value))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $items === [] ? null : $items;
    }
}
