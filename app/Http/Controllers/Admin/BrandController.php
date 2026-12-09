<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Attribute;
use App\Models\BrandListingWizardStep;
use App\Models\PhoneModel;
use App\Services\ImageService;
use App\Services\SystemOptions;
use App\Support\PersianSearch;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BrandController extends Controller
{
    use Concerns\InteractsWithAdminPagination;

    public function index(Request $request)
    {
        $perPage = $this->adminPerPage($request);
        $perPageOptions = $this->adminPerPageOptions();
        $deviceType = $request->query('device_type', 'mobile');
        abort_unless(is_string($deviceType) && isset(PhoneModel::DEVICE_TYPES[$deviceType]), 422);
        $query = Brand::where('device_type', $deviceType)
            ->when($request->filled('q'), fn ($query) => PersianSearch::filterCatalog($query, $request->string('q')->toString(), ['name', 'name_en']))
            ->orderBy('name');
        if ($request->expectsJson()) {
            return response()->json($query->limit(12)->get()->map(fn (Brand $brand) => [
                'value' => $brand->name,
                'label' => $brand->name,
                'secondary' => $brand->name_en,
            ]));
        }
        $brands = $query->withCount('phoneModels')->withExists('listings')->paginate($perPage)->withQueryString();

        return view('admin.brands.index', compact('brands', 'deviceType', 'perPageOptions'));
    }

    public function store(Request $request, ImageService $imageService, SystemOptions $options): RedirectResponse
    {
        $validated = $this->validated($request, $options);
        $deviceType = $request->validate([
            'device_type' => ['sometimes', 'required', Rule::in(array_keys(PhoneModel::DEVICE_TYPES))],
        ])['device_type'] ?? 'mobile';
        $imagePath = null;

        try {
            if ($request->hasFile('featured_image')) {
                $imagePath = $imageService->store($request->file('featured_image'), 'brands', false)['path'];
            }

            Brand::create([
                ...$validated,
                'device_type' => $deviceType,
                'featured_image' => $imagePath,
                'slug' => $this->uniqueSlug($validated['name_en'] ?? $validated['name']),
                'is_active' => true,
                'can_post_listings' => $validated['can_post_listings'] ?? true,
            ]);
        } catch (\Throwable $exception) {
            $imageService->delete($imagePath);
            report($exception);

            return back()->withInput()->with('error', 'ثبت برند انجام نشد. لطفاً دوباره تلاش کنید.');
        }

        return back()->with('status', 'برند جدید اضافه شد.');
    }

    public function update(Request $request, Brand $brand, ImageService $imageService, SystemOptions $options): RedirectResponse
    {
        $validated = $this->validated($request, $options);
        $oldImagePath = $brand->featured_image;
        $newImagePath = $oldImagePath;

        try {
            if ($request->hasFile('featured_image')) {
                $newImagePath = $imageService->store($request->file('featured_image'), 'brands', false)['path'];
            } elseif ($request->boolean('remove_featured_image')) {
                $newImagePath = null;
            }

            $brand->update([
                ...$validated,
                'featured_image' => $newImagePath,
                'slug' => $this->uniqueSlug($validated['name_en'] ?? $validated['name'], $brand),
                'can_post_listings' => array_key_exists('can_post_listings', $validated)
                    ? (bool) $validated['can_post_listings']
                    : (bool) $brand->can_post_listings,
            ]);

            if ($newImagePath !== $oldImagePath && $oldImagePath && Str::startsWith($oldImagePath, 'brands/')
                && ! Brand::where('featured_image', $oldImagePath)->exists()) {
                Storage::disk('public')->delete($oldImagePath);
            }
        } catch (\Throwable $exception) {
            if ($newImagePath !== $oldImagePath) {
                $imageService->delete($newImagePath);
            }
            report($exception);

            return back()->withInput()->with('error', 'ویرایش برند انجام نشد. لطفاً دوباره تلاش کنید.');
        }

        return back()->with('status', 'برند به‌روزرسانی شد.');
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        if ($brand->listings()->exists()) {
            return back()->withErrors(['brand' => 'این برند آگهی وابسته دارد. می‌توانید برند را غیرفعال کنید.']);
        }

        try {
            $brand->delete();
        } catch (QueryException $exception) {
            if (! in_array((string) $exception->getCode(), ['23000', '23503'], true)) {
                throw $exception;
            }

            return back()->withErrors(['brand' => 'این برند آگهی وابسته دارد. می‌توانید برند را غیرفعال کنید.']);
        }

        $imagePath = $brand->featured_image;
        if ($imagePath && Str::startsWith($imagePath, 'brands/') && ! Brand::where('featured_image', $imagePath)->exists()) {
            Storage::disk('public')->delete($imagePath);
        }

        return back()->with('status', 'برند حذف شد.');
    }

    public function toggle(Request $request, Brand $brand): RedirectResponse|JsonResponse
    {
        $brand->update(['is_active' => ! $brand->is_active]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'وضعیت برند تغییر کرد.',
                'is_active' => $brand->is_active,
                'status_label' => $brand->is_active ? 'فعال' : 'غیرفعال',
            ]);
        }

        return back()->with('status', 'وضعیت برند تغییر کرد.');
    }

    public function togglePosting(Brand $brand): RedirectResponse
    {
        $brand->update(['can_post_listings' => ! $brand->can_post_listings]);

        return back()->with('status', 'وضعیت ثبت آگهی برای برند تغییر کرد.');
    }

    public function wizardSteps(Brand $brand)
    {
        $brand->load(['wizardSteps.attribute']);
        $defaultSteps = $this->defaultWizardSteps($brand);

        return view('admin.brands.wizard-steps', [
            'brand' => $brand,
            'defaultSteps' => $defaultSteps,
            'attributes' => Attribute::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'models' => PhoneModel::query()->where('brand_id', $brand->id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_fa', 'name_en']),
        ]);
    }

    public function materializeWizardSteps(Brand $brand): RedirectResponse
    {
        if ($brand->wizardSteps()->exists()) {
            return back()->with('status', 'مراحل اختصاصی این برند قبلاً ایجاد شده‌اند.');
        }

        foreach ($this->defaultWizardSteps($brand) as $step) {
            $data = [
                'step_type' => $step->step_type,
                'attribute_id' => $step->attribute?->id,
                'display_type' => $step->display_type,
                'is_required' => $step->is_required,
                'priority' => $step->sort_order,
                'sort_order' => $step->sort_order,
            ];
            if ($this->extendedWizardSchemaReady()) {
                $data += ['is_active' => true, 'is_independent' => false, 'next_action' => 'continue'];
            } else {
                unset($data['priority']);
            }
            $brand->wizardSteps()->create($data);
        }

        return back()->with('status', 'مراحل پیش‌فرض به مراحل اختصاصی تبدیل شدند و اکنون قابل جابه‌جایی و حذف هستند.');
    }

    public function reorderWizardSteps(Request $request, Brand $brand): RedirectResponse
    {
        $validated = $request->validate([
            'sort_orders' => ['required', 'array'],
            'sort_orders.*' => ['required', 'integer', 'min:1', 'max:999'],
        ]);

        $steps = $brand->wizardSteps()->get();
        $orderedSteps = $steps
            ->sortBy(fn (BrandListingWizardStep $step): int => (int) ($validated['sort_orders'][$step->id] ?? PHP_INT_MAX))
            ->values();

        DB::transaction(function () use ($orderedSteps): void {
            foreach ($orderedSteps as $index => $step) {
                $step->update(['sort_order' => $index + 1]);
            }
        });

        return back()->with('status', 'ترتیب مراحل با موفقیت ذخیره شد.');
    }

    /** @return Collection<int, object> */
    private function defaultWizardSteps(Brand $brand): Collection
    {
        $steps = collect();

        if ($brand->phoneSeries()->where('is_active', true)->exists()) {
            $steps->push((object) [
                'step_type' => 'series',
                'display_type' => 'buttons',
                'is_required' => true,
                'sort_order' => 1,
                'attribute' => null,
            ]);
        }

        $steps->push((object) [
            'step_type' => 'model',
            'display_type' => 'buttons',
            'is_required' => true,
            'sort_order' => 2,
            'attribute' => null,
        ]);

        Attribute::query()
            ->where('is_active', true)
            ->whereHas('phoneModels', fn ($query) => $query->where('brand_id', $brand->id))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->values()
            ->each(function (Attribute $attribute, int $index) use ($steps): void {
                $steps->push((object) [
                    'step_type' => 'attribute',
                    'display_type' => in_array($attribute->slug, ['battery_health', 'ram'], true) ? 'swiper' : 'buttons',
                    'is_required' => (bool) $attribute->is_required,
                    'sort_order' => $index + 3,
                    'attribute' => $attribute,
                ]);
            });

        return $steps;
    }

    public function storeWizardStep(Request $request, Brand $brand): RedirectResponse
    {
        $validated = $request->validate([
            'step_type' => ['required', 'in:series,model,attribute'],
            'attribute_id' => ['nullable', 'integer', 'exists:attributes,id'],
            'display_type' => ['required', 'in:buttons,swiper'],
            'is_required' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'is_independent' => ['nullable', 'boolean'],
            'parent_step_id' => ['nullable', 'integer', 'exists:brand_listing_wizard_steps,id'],
            'next_action' => ['nullable', 'in:continue,complete'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:999'],
            'sort_order' => ['required', 'integer', 'min:1', 'max:999'],
        ], [
            'sort_order.required' => 'اولویت مرحله را وارد کنید.',
        ]);

        if ($validated['step_type'] === 'attribute' && empty($validated['attribute_id'])) {
            return back()->withInput()->withErrors(['attribute_id' => 'برای مرحله ویژگی، انتخاب ویژگی الزامی است.']);
        }

        if ($validated['step_type'] !== 'attribute') {
            $validated['attribute_id'] = null;
        }

        if (! empty($validated['parent_step_id'])) {
            $parent = BrandListingWizardStep::query()->whereKey($validated['parent_step_id'])->firstOrFail();
            abort_unless($parent->brand_id === $brand->id, 422);
        }

        if ($validated['step_type'] === 'attribute' && BrandListingWizardStep::query()->where('brand_id', $brand->id)->where('step_type', 'attribute')->where('attribute_id', $validated['attribute_id'])->exists()) {
            return back()->withInput()->withErrors(['attribute_id' => 'این ویژگی قبلاً در مرحله‌ساز برند اضافه شده است.']);
        }

        $data = [
            ...$validated,
            'is_required' => (bool) ($validated['is_required'] ?? true),
            'priority' => (int) ($validated['priority'] ?? $validated['sort_order']),
        ];
        if ($this->extendedWizardSchemaReady()) {
            $data += [
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'is_independent' => (bool) ($validated['is_independent'] ?? false),
                'next_action' => $validated['next_action'] ?? 'continue',
            ];
        } else {
            unset($data['is_active'], $data['is_independent'], $data['parent_step_id'], $data['next_action'], $data['priority']);
        }
        $brand->wizardSteps()->create($data);

        return back()->with('status', 'مرحله به مرحله‌ساز برند اضافه شد.');
    }

    public function updateWizardStep(Request $request, Brand $brand, BrandListingWizardStep $wizardStep): RedirectResponse
    {
        abort_unless($wizardStep->brand_id === $brand->id, 404);
        $validated = $request->validate([
            'display_type' => ['required', 'in:buttons,swiper'],
            'is_required' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'is_independent' => ['nullable', 'boolean'],
            'parent_step_id' => ['nullable', 'integer', 'exists:brand_listing_wizard_steps,id'],
            'next_action' => ['nullable', 'in:continue,complete'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:999'],
            'sort_order' => ['required', 'integer', 'min:1', 'max:999'],
        ]);
        if (! empty($validated['parent_step_id'])) {
            $parent = BrandListingWizardStep::query()->whereKey($validated['parent_step_id'])->firstOrFail();
            abort_unless($parent->brand_id === $brand->id && $parent->id !== $wizardStep->id, 422);
        }
        $data = [
            ...$validated,
            'is_required' => (bool) ($validated['is_required'] ?? false),
        ];
        if ($this->extendedWizardSchemaReady()) {
            $data += [
                'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : (bool) ($wizardStep->is_active ?? true),
                'is_independent' => array_key_exists('is_independent', $validated) ? (bool) $validated['is_independent'] : (bool) ($wizardStep->is_independent ?? false),
                'priority' => (int) ($validated['priority'] ?? ($wizardStep->priority ?? $validated['sort_order'])),
                'next_action' => $validated['next_action'] ?? ($wizardStep->next_action ?? 'continue'),
            ];
        } else {
            unset($data['is_active'], $data['is_independent'], $data['parent_step_id'], $data['next_action'], $data['priority']);
        }
        $wizardStep->update($data);

        return back()->with('status', 'مرحله به‌روزرسانی شد.');
    }

    public function destroyWizardStep(Brand $brand, BrandListingWizardStep $wizardStep): RedirectResponse
    {
        abort_unless($wizardStep->brand_id === $brand->id, 404);
        $wizardStep->delete();

        return back()->with('status', 'مرحله حذف شد.');
    }

    private function validated(Request $request, SystemOptions $options): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'name_en' => ['nullable', 'string', 'max:100'],
            'can_post_listings' => ['nullable', 'boolean'],
            'featured_image' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp,heic,heif',
                'max:'.($options->maxImageUploadMb() * 1024),
            ],
            'remove_featured_image' => ['nullable', 'boolean'],
        ], [
            'featured_image.mimes' => 'تصویر شاخص برند باید jpg، jpeg، png، webp، heic یا heif باشد.',
            'featured_image.max' => 'حجم تصویر شاخص برند نباید بیشتر از '. $options->maxImageUploadMb().' مگابایت باشد.',
        ]);

        unset($validated['remove_featured_image']);

        return $validated;
    }

    private function uniqueSlug(string $name, ?Brand $except = null): string
    {
        $baseSlug = Str::slug($name) ?: 'brand';
        $slug = $baseSlug;
        $suffix = 2;
        while (Brand::where('slug', $slug)->when($except, fn ($query) => $query->whereKeyNot($except->id))->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        return $slug;
    }

    private function extendedWizardSchemaReady(): bool
    {
        return Schema::hasColumn('brand_listing_wizard_steps', 'is_active');
    }
}
