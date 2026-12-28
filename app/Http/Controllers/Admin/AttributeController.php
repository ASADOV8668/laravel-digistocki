<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttributeType;
use App\Http\Controllers\Controller;
use App\Models\Attribute as ListingAttribute;
use App\Models\AttributeOptionRestriction;
use App\Models\PhoneModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AttributeController extends Controller
{
    use Concerns\InteractsWithAdminPagination;

    public function index(Request $request)
    {
        $perPage = $this->adminPerPage($request);
        $perPageOptions = $this->adminPerPageOptions();
        $attributes = ListingAttribute::withCount('phoneModels')
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->string('q').'%'))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        // Keep the full model list out of the page HTML. The visibility picker
        // loads models on demand from the AJAX endpoint below.
        $activeModelIds = PhoneModel::query()
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $attributes->getCollection()->each(function (ListingAttribute $attribute) use ($activeModelIds): void {
            $selectedModelIds = array_map('intval', $attribute->visibility_model_ids ?? []);
            $attribute->visible_model_count = match ($attribute->visibility_rule ?: 'all') {
                'include' => count(array_intersect($activeModelIds, $selectedModelIds)),
                'exclude' => count(array_diff($activeModelIds, $selectedModelIds)),
                default => count($activeModelIds),
            };
        });

        return view('admin.attributes.index', [
            'attributes' => $attributes,
            'types' => AttributeType::cases(),
            'perPageOptions' => $perPageOptions,
        ]);
    }

    public function models(Request $request): JsonResponse
    {
        $query = trim((string) $request->input('q'));
        $selectedIds = collect((array) $request->input('selected_ids', []))
            ->map(fn ($id): int => (int) $id)
            ->filter()
            ->values()
            ->all();

        return response()->json(PhoneModel::query()
            ->where('is_active', true)
            ->with('brand:id,name,name_en')
            ->when($query !== '' || $selectedIds !== [], function ($builder) use ($query, $selectedIds): void {
                $builder->where(function ($builder) use ($query, $selectedIds): void {
                    if ($query !== '') {
                        $builder->where('name', 'like', '%'.$query.'%')
                            ->orWhere('name_fa', 'like', '%'.$query.'%')
                            ->orWhere('name_en', 'like', '%'.$query.'%')
                            ->orWhereHas('brand', fn ($brand) => $brand->where('name', 'like', '%'.$query.'%')->orWhere('name_en', 'like', '%'.$query.'%'));
                    }

                    if ($selectedIds !== []) {
                        $builder->orWhereIn('id', $selectedIds);
                    }
                });
            })
            ->orderBy('brand_id')
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'brand_id', 'name', 'name_fa', 'name_en'])
            ->map(fn (PhoneModel $model): array => [
                'id' => $model->id,
                'brand_id' => $model->brand_id,
                'label' => ($model->brand?->name ?: $model->brand?->name_en).' · '.($model->name_fa ?: $model->name),
                'search' => implode(' ', array_filter([$model->brand?->name, $model->brand?->name_en, $model->name, $model->name_fa, $model->name_en])),
            ])->values());
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        $attribute = ListingAttribute::create($validated);
        $this->syncVisibilityModels($attribute);

        return back()->with('status', 'ویژگی جدید اضافه شد.');
    }

    public function update(Request $request, ListingAttribute $attribute)
    {
        $attribute->update($this->validated($request, $attribute));
        if ($attribute->wasChanged(['visibility_rule', 'visibility_model_ids'])) {
            $this->syncVisibilityModels($attribute);
        }
        $this->cleanOptionRestrictions($attribute->refresh());

        return back()->with('status', 'ویژگی به‌روزرسانی شد.');
    }

    public function destroy(ListingAttribute $attribute)
    {
        abort_unless(request()->user()?->canDeleteAttributes(), 403);
        $attribute->optionRestrictions()->delete();
        $attribute->modelAttributes()->delete();
        $attribute->delete();

        return back()->with('status', 'ویژگی حذف شد.');
    }

    public function optionRestrictions(ListingAttribute $attribute)
    {
        abort_unless($attribute->supportsCustomOptions(), 404);

        $rules = $attribute->optionRestrictions()->get();
        $modelIds = $rules->flatMap(fn (AttributeOptionRestriction $rule) => array_map('intval', $rule->phone_model_ids ?? []))->unique();
        $settings = $attribute->modelAttributes()->where(function ($query) use ($modelIds) {
            $query->whereNotNull('custom_options')->orWhereIn('phone_model_id', $modelIds);
        })->with('phoneModel.brand')->get();
        $attribute->setRelation('optionRestrictions', $rules);
        $attribute->setRelation('modelAttributes', $settings);
        $models = PhoneModel::query()->whereIn('id', $modelIds)->with('brand:id,name,name_en')->get()->keyBy('id');
        $rulesPayload = $rules->map(fn (AttributeOptionRestriction $rule): array => [
            'id' => $rule->id,
            'options' => array_values(array_map('strval', $rule->options ?? [])),
            'models' => collect($rule->phone_model_ids ?? [])->map(fn ($id): array => [
                'id' => (int) $id,
                'label' => $models->get((int) $id)?->brand?->name.' · '.($models->get((int) $id)?->name_fa ?: $models->get((int) $id)?->name),
            ])->filter(fn (array $model): bool => $model['label'] !== ' · ')->values()->all(),
        ])->values()->all();

        return view('admin.attributes.option-restrictions', [
            'attribute' => $attribute,
            'rules' => $rulesPayload,
            'modelOptions' => $settings->filter(fn ($setting) => $setting->phoneModel !== null),
        ]);
    }

    public function storeOptionRestriction(Request $request, ListingAttribute $attribute)
    {
        abort_unless($attribute->supportsOptionRestrictions(), 404);
        $options = array_values(array_map('strval', $attribute->options ?? []));
        $validated = $request->validate([
            'phone_model_ids' => ['required', 'array', 'min:1'],
            'phone_model_ids.*' => ['integer', 'distinct', 'exists:phone_models,id'],
            'options' => ['required', 'array', 'min:1'],
            'options.*' => ['string', 'distinct', Rule::in($options)],
        ], [
            'phone_model_ids.required' => 'حداقل یک مدل را انتخاب کنید.',
            'options.required' => 'حداقل یک گزینه را انتخاب کنید.',
            'options.*.in' => 'یکی از گزینه‌های انتخاب‌شده معتبر نیست.',
        ]);

        DB::transaction(function () use ($attribute, $validated): void {
            $modelIds = array_map('intval', $validated['phone_model_ids']);
            $attribute->optionRestrictions()->create(['phone_model_ids' => $modelIds, 'options' => $validated['options']]);
            $attribute->modelAttributes()->whereIn('phone_model_id', $modelIds)
                ->whereNotNull('custom_options')->update(['custom_options' => null]);
        });

        return back()->with('status', 'محدودسازی گزینه‌ها ذخیره شد.');
    }

    public function updateModelOptions(Request $request, ListingAttribute $attribute, PhoneModel $phoneModel)
    {
        abort_unless($attribute->supportsCustomOptions(), 404);
        $settings = $attribute->modelAttributes()->where('phone_model_id', $phoneModel->id)->firstOrFail();
        $data = $request->validate(['options' => ['nullable', 'string', 'max:2000']]);
        $options = $attribute->parseModelOptions($data['options'] ?? null, 'options');
        $settings->update(['custom_options' => $settings->custom_options === null
            && $options === $attribute->optionsForModel($phoneModel->id) ? null : $options]);

        return back()->with('status', 'گزینه‌های مدل به‌روزرسانی شد.');
    }

    public function destroyOptionRestriction(ListingAttribute $attribute, AttributeOptionRestriction $optionRestriction)
    {
        abort_unless($optionRestriction->attribute_id === $attribute->id, 404);
        $optionRestriction->delete();

        return back()->with('status', 'محدودسازی حذف شد.');
    }

    public function toggle(Request $request, ListingAttribute $attribute): RedirectResponse|JsonResponse
    {
        $attribute->update(['is_active' => ! $attribute->is_active]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'وضعیت ویژگی تغییر کرد.',
                'is_active' => $attribute->is_active,
                'status_label' => $attribute->is_active ? 'فعال' : 'غیرفعال',
            ]);
        }

        return back()->with('status', 'وضعیت ویژگی تغییر کرد.');
    }

    private function validated(Request $request, ?ListingAttribute $attribute = null): array
    {
        if (! $request->filled('visibility_rule')) {
            $request->merge(['visibility_rule' => 'all']);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(AttributeType::class)],
            'unit' => ['nullable', 'string', 'max:20'],
            'options' => ['nullable', 'string', Rule::requiredIf(fn () => in_array($request->input('type'), [AttributeType::Select->value, AttributeType::MultiSelect->value], true))],
            'option_keys' => ['nullable', 'array'],
            'option_keys.*' => ['nullable', 'string', 'max:100'],
            'option_labels' => ['nullable', 'array'],
            'option_labels.*' => ['nullable', 'string', 'max:100'],
            'is_filterable' => ['nullable', 'boolean'],
            'is_required' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'visibility_rule' => ['required', Rule::in(['all', 'include', 'exclude'])],
            'visibility_model_ids' => ['nullable', 'array'],
            'visibility_model_ids.*' => ['integer', 'distinct', 'exists:phone_models,id'],
        ]);
        $options = filled($data['options'] ?? null) ? collect(preg_split('/[,،\n]+/u', $data['options']))->map(fn ($option) => trim($option))->filter()->unique()->values()->all() : [];
        if (in_array($data['type'], [AttributeType::Select->value, AttributeType::MultiSelect->value], true) && $options === []) {
            throw ValidationException::withMessages(['options' => 'حداقل یک گزینه معتبر وارد کنید.']);
        }
        $data['options'] = $options ?: null;
        $data['option_labels'] = $data['type'] === AttributeType::Select->value
            && ($attribute?->slug === 'color' || str($data['name'])->lower()->contains('رنگ'))
                ? collect($data['option_keys'] ?? [])
                    ->mapWithKeys(fn ($key, $index): array => [(string) $key => trim((string) ($data['option_labels'][$index] ?? ''))])
                    ->filter(fn (string $label, string $key): bool => $label !== '' && in_array($key, $options, true))
                    ->all()
                : null;
        unset($data['option_keys']);
        $data['is_filterable'] = $request->boolean('is_filterable');
        $data['is_required'] = $request->boolean('is_required');
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['visibility_rule'] = $data['visibility_rule'] ?? 'all';
        $data['visibility_model_ids'] = $data['visibility_rule'] === 'all'
            ? []
            : collect($data['visibility_model_ids'] ?? [])->map(fn ($id): int => (int) $id)->unique()->values()->all();

        if ($data['visibility_rule'] !== 'all' && $data['visibility_model_ids'] === []) {
            throw ValidationException::withMessages(['visibility_model_ids' => 'برای این شرط حداقل یک مدل را انتخاب کنید.']);
        }

        return $data;
    }

    private function cleanOptionRestrictions(ListingAttribute $attribute): void
    {
        $allowedOptions = array_map('strval', $attribute->options ?? []);

        if (! $attribute->supportsOptionRestrictions()) {
            $attribute->optionRestrictions()->delete();

            return;
        }

        $attribute->optionRestrictions()->get()->each(function (AttributeOptionRestriction $rule) use ($allowedOptions): void {
            $cleanOptions = collect($rule->options ?? [])
                ->map(fn ($option): string => (string) $option)
                ->filter(fn (string $option): bool => in_array($option, $allowedOptions, true))
                ->unique()
                ->values()
                ->all();

            if ($cleanOptions === []) {
                $rule->delete();
            } else {
                $rule->update(['options' => $cleanOptions]);
            }
        });
    }

    private function syncVisibilityModels(ListingAttribute $attribute): void
    {
        $modelQuery = PhoneModel::query()->where('is_active', true);

        if ($attribute->visibility_rule === 'include') {
            $modelQuery->whereIn('id', $attribute->visibility_model_ids ?? []);
        } elseif ($attribute->visibility_rule === 'exclude') {
            $modelQuery->whereNotIn('id', $attribute->visibility_model_ids ?? []);
        }

        $modelIds = $modelQuery->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $attribute->modelAttributes()->whereNotIn('phone_model_id', $modelIds)->delete();

        foreach ($modelIds as $modelId) {
            $attribute->modelAttributes()->firstOrCreate(
                ['phone_model_id' => $modelId],
                ['is_required' => $attribute->is_required, 'sort_order' => $attribute->sort_order],
            );
        }
    }
}
