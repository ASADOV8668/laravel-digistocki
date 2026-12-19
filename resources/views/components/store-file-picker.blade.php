@props(['id', 'name', 'cameraName', 'required' => false])

<div data-file-upload x-data="{ fileName: '', cameraSelected: false }" {{ $attributes }}>
    <div class="flex flex-wrap items-center gap-2">
        <label for="{{ $id }}" class="store-file-action inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-primary-50 px-3 py-2 text-xs font-bold text-primary hover:bg-primary-100 focus-within:ring-2 focus-within:ring-primary">
            <x-heroicon-o-paper-clip class="h-4 w-4" /> انتخاب فایل
            <input id="{{ $id }}" name="{{ $name }}" type="file" accept=".jpg,.jpeg,.png,.webp,.heic,.heif"
                class="sr-only" @required($required) x-bind:required="@js($required) && !cameraSelected"
                x-ref="file" x-on:change="if ($event.target.files.length) { $refs.camera.value = ''; $refs.camera.setCustomValidity(''); cameraSelected = false; fileName = $event.target.files[0].name }">
        </label>
        <label for="{{ $id }}-camera" class="store-file-action inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-primary-50 px-3 py-2 text-xs font-bold text-primary hover:bg-primary-100 focus-within:ring-2 focus-within:ring-primary">
            <x-heroicon-o-camera class="h-4 w-4" /> انتخاب با دوربین
            <input id="{{ $id }}-camera" name="{{ $cameraName }}" type="file" accept="image/*" capture="environment"
                class="sr-only" x-ref="camera"
                x-on:change="if ($event.target.files.length) { $refs.file.value = ''; $refs.file.setCustomValidity(''); cameraSelected = true; fileName = $event.target.files[0].name }">
        </label>
    </div>
    <p x-show="fileName" x-cloak x-text="fileName" class="mt-1 break-all text-xs text-slate-500" aria-live="polite"></p>
</div>
