<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttributeType;
use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\AttributeOptionRestriction;
use App\Models\Brand;
use App\Models\PhoneModel;
use App\Models\PhoneSeries;
use App\Services\DefaultListingImage;
use App\Support\PersianSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PhoneModelController extends Controller
{
    use Concerns\InteractsWithAdminPagination;

    public function index(Request $request, DefaultListingImage $gallery)
    {
        $perPage = $this->adminPerPage($request);
        $perPageOptions = $this->adminPerPageOptions();
        $deviceType = $request->query('device_type', 'mobile');
        abort_if(! is_string($deviceType) || ! isset(PhoneModel::DEVICE_TYPES[$deviceType]), 422);
        $query = PhoneModel::query()->where('device_type', $deviceType)
            ->when($request->filled('brand_id'), fn ($query) => $query->where('brand_id', $request->integer('brand_id')))
            ->when($request->filled('phone_series_id'), fn ($query) => $query->where('phone_series_id', $request->integer('phone_series_id')))
            ->when($request->filled('q'), fn ($query) => PersianSearch::filterCatalog($query, $request->string('q')->toString(), ['name', 'name_fa', 'name_en']))
            ->orderBy('name');
        if ($request->expectsJson()) {
            return response()->json($query->with('brand')->limit(12)->get()->map(fn (PhoneModel $model) => [
                'value' => $model->name_en ?: $model->name,
                'label' => $model->name_fa ?: $model->name,
                'secondary' => $model->brand?->name,
            ]));
        }
        $models = $query->with(['brand', 'modelAttributes', 'attributes' => fn ($query) => $query->where('attributes.is_active', true)->orderBy('model_attributes.sort_order')])
            ->withCount('listings')->paginate($perPage)->withQueryString();

        $catalogOptions = Attribute::with(['optionRestrictions', 'modelAttributes' => fn ($query) => $query->whereIn('phone_model_id', $models->modelKeys())])
            ->whereIn('slug', ['color', 'storage'])->get()->keyBy('slug');
        $color = $catalogOptions->get('color');
        $storage = $catalogOptions->get('storage');
        $modelImages = $models->getCollection()->mapWithKeys(function (PhoneModel $model) use ($color, $gallery) {
            $colors = ['', ...($color?->optionsForModel($model->id) ?? [])];

            return [$model->id => collect($colors)->mapWithKeys(fn ($option) => [$option => $gallery->url($model->id, $option, $model->slug)])];
        });
        $modelStorage = $models->getCollection()->mapWithKeys(fn (PhoneModel $model) => [
            $model->id => $storage?->optionsForModel($model->id) ?? [],
        ]);

        return view('admin.phone-models.index', ['models' => $models, 'modelImages' => $modelImages, 'modelStorage' => $modelStorage, 'storageUnit' => $storage?->unit, 'deviceType' => $deviceType, 'brands' => Brand::where('device_type', $deviceType)->orderBy('name')->get(), 'series' => PhoneSeries::query()->with('brand')->whereHas('brand', fn ($query) => $query->where('device_type', $deviceType))->orderBy('brand_id')->orderBy('sort_order')->get(), 'attributes' => Attribute::where('is_active', true)->with(['optionRestrictions', 'modelAttributes' => fn ($query) => $query->whereIn('phone_model_id', $models->modelKeys())])->orderBy('sort_order')->get(), 'perPageOptions' => $perPageOptions]);
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        DB::transaction(function () use ($validated): void {
            $model = PhoneModel::create([...$this->modelData($validated), 'slug' => $this->uniqueSlug($validated['brand_id'], $validated['name_en'] ?? $validated['name']), 'is_active' => true]);
            $this->syncAttributes($model, $validated);
        });

        return back()->with('status', 'مدل جدید اضافه شد.');
    }

    public function update(Request $request, PhoneModel $phoneModel)
    {
        $validated = $this->validated($request, $phoneModel->device_type);
        DB::transaction(function () use ($phoneModel, $validated): void {
            $phoneModel = PhoneModel::query()->lockForUpdate()->findOrFail($phoneModel->id);
            $phoneModel->update([...$this->modelData($validated), 'slug' => $this->uniqueSlug($validated['brand_id'], $validated['name_en'] ?? $validated['name'], $phoneModel)]);
            $this->syncAttributes($phoneModel, $validated);
        });

        return back()->with('status', 'مدل و ویژگی‌های آن به‌روزرسانی شد.');
    }

    public function toggle(Request $request, PhoneModel $phoneModel): RedirectResponse|JsonResponse
    {
        $phoneModel->update(['is_active' => ! $phoneModel->is_active]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'وضعیت مدل تغییر کرد.',
                'is_active' => $phoneModel->is_active,
                'status_label' => $phoneModel->is_active ? 'فعال' : 'غیرفعال',
            ]);
        }

        return back()->with('status', 'وضعیت مدل تغییر کرد.');
    }

    public function destroy(PhoneModel $phoneModel): RedirectResponse
    {
        $id = $phoneModel->id;

        try {
            $deleted = DB::transaction(function () use ($id): bool {
                $model = PhoneModel::query()->lockForUpdate()->findOrFail($id);
                if ($model->listings()->exists()) {
                    return false;
                }

                foreach (Attribute::whereJsonContains('visibility_model_ids', $id)->get() as $attribute) {
                    $attribute->update(['visibility_model_ids' => array_values(array_filter(
                        $attribute->visibility_model_ids ?? [], fn ($value) => (int) $value !== $id
                    ))]);
                }
                foreach (AttributeOptionRestriction::whereJsonContains('phone_model_ids', $id)->get() as $rule) {
                    $remaining = array_values(array_filter($rule->phone_model_ids ?? [], fn ($value) => (int) $value !== $id));
                    $remaining === [] ? $rule->delete() : $rule->update(['phone_model_ids' => $remaining]);
                }

                return (bool) $model->delete();
            });
        } catch (QueryException $exception) {
            if (! in_array((string) $exception->getCode(), ['23000', '23503', '19'], true)) {
                throw $exception;
            }
            $deleted = false;
        }

        if (! $deleted) {
            return back()->withErrors(['model' => 'این مدل آگهی یا وابستگی ثبت‌شده دارد و قابل حذف نیست. می‌توانید آن را غیرفعال کنید.']);
        }

        Storage::disk('public')->deleteDirectory('device-gallery/'.$id);

        return back()->with('status', 'مدل حذف شد.');
    }

    private function validated(Request $request, ?string $currentDeviceType = null): array
    {
        $deviceType = $currentDeviceType ?? $request->input('device_type', 'mobile');

        return $request->validate([
            'brand_id' => ['required', 'integer', Rule::exists('brands', 'id')->where('device_type', is_string($deviceType) ? $deviceType : '')],
            'device_type' => ['sometimes', 'required', Rule::in($currentDeviceType ? [$currentDeviceType] : array_keys(PhoneModel::DEVICE_TYPES))],
            'phone_series_id' => ['nullable', 'integer', Rule::exists('phone_series', 'id')->where(fn ($query) => $query->where('brand_id', $request->integer('brand_id')))],
            'name' => ['required', 'string', 'max:100'],
            'name_fa' => ['nullable', 'string', 'max:100'],
            'name_en' => ['nullable', 'string', 'max:100'],
            'release_year' => ['nullable', 'integer', 'between:2000,2100'],
            'attribute_ids' => ['array'],
            'attribute_ids.*' => ['integer', 'distinct', 'exists:attributes,id'],
            'required_attribute_ids' => ['array'],
            'required_attribute_ids.*' => ['integer', 'exists:attributes,id'],
            'attribute_options' => ['array'],
            'attribute_options.*' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function modelData(array $validated): array
    {
        return array_intersect_key($validated, ['device_type' => true]) + ['brand_id' => $validated['brand_id'], 'phone_series_id' => $validated['phone_series_id'] ?? null, 'name' => $validated['name'], 'name_fa' => $validated['name_fa'] ?? $validated['name'], 'name_en' => $validated['name_en'] ?? $validated['name'], 'release_year' => $validated['release_year'] ?? null];
    }

    private function uniqueSlug(int|string $brandId, string $name, ?PhoneModel $except = null): string
    {
        $baseSlug = Str::slug($name) ?: 'model';
        $slug = $baseSlug;
        $suffix = 2;
        while (PhoneModel::where('brand_id', $brandId)->where('slug', $slug)->when($except, fn ($query) => $query->whereKeyNot($except->id))->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        return $slug;
    }

    private function syncAttributes(PhoneModel $model, array $validated): void
    {
        $attributeIds = collect($validated['attribute_ids'] ?? [])->map(fn ($id) => (int) $id)->values();
        $requiredIds = array_map('intval', $validated['required_attribute_ids'] ?? []);
        $optionInputs = $validated['attribute_options'] ?? [];
        $attributes = Attribute::with(['optionRestrictions', 'modelAttributes' => fn ($query) => $query->where('phone_model_id', $model->id)])
            ->whereKey($attributeIds->all())->get()->keyBy('id');

        // The editor lists active features. Keep the existing links for inactive features.
        $model->modelAttributes()->whereNotIn('attribute_id', $attributeIds->all())
            ->whereHas('attribute', fn ($query) => $query->where('is_active', true))->delete();

        foreach ($attributeIds as $sort => $id) {
            $attribute = $attributes->get($id);
            $settings = ['is_required' => in_array($id, $requiredIds, true), 'sort_order' => $sort];
            if ($attribute->supportsCustomOptions() && array_key_exists($id, $optionInputs)) {
                $options = $attribute->parseModelOptions($optionInputs[$id], 'attribute_options.'.$id);
                $settings['custom_options'] = $attribute->customOptionsForModel($model->id) === null
                    && $options === $attribute->optionsForModel($model->id) ? null : $options;
            }
            $model->modelAttributes()->updateOrCreate(['attribute_id' => $id], $settings);
        }
    }
}
