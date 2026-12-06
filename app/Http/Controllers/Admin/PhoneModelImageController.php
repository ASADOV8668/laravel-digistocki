<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\PhoneModel;
use App\Services\DefaultListingImage;
use App\Services\ImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PhoneModelImageController extends Controller
{
    public function update(Request $request, PhoneModel $phoneModel, DefaultListingImage $gallery, ImageService $images)
    {
        $data = $request->validate([
            'color' => $this->colorRules($phoneModel),
            'image' => ['required', 'file', 'mimes:jpeg,jpg,png,webp', 'max:8192', 'dimensions:max_width=6000,max_height=6000'],
        ]);

        $encoded = $images->encodeGalleryImage($data['image']);
        $path = $gallery->path($phoneModel->id, $data['color'] ?? '');
        if (! Storage::disk('public')->put($path, $encoded)) {
            throw ValidationException::withMessages(['image' => 'ذخیرهٔ تصویر انجام نشد.']);
        }

        return back()->with(['status' => 'تصویر پیش‌فرض ذخیره شد.', 'image_model' => $phoneModel->id, 'image_color' => $data['color'] ?? '']);
    }

    public function destroy(Request $request, PhoneModel $phoneModel, DefaultListingImage $gallery)
    {
        $data = $request->validate(['color' => $this->colorRules($phoneModel)]);
        if (! $gallery->remove($phoneModel->id, $data['color'] ?? '', $phoneModel->slug)) {
            throw ValidationException::withMessages(['image' => 'حذف تصویر انجام نشد.']);
        }

        return back()->with(['status' => 'تصویر پیش‌فرض حذف شد.', 'image_model' => $phoneModel->id, 'image_color' => $data['color'] ?? '']);
    }

    private function colorRules(PhoneModel $model): array
    {
        $colors = Attribute::where('slug', 'color')->first()?->optionsForModel($model->id) ?? [];

        return ['nullable', 'string', Rule::in($colors)];
    }
}
