<?php
use App\Http\Controllers\Admin\AdminPreviewController;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;
Route::middleware(['auth',EnsureUserIsAdmin::class])->prefix('admin/preview')->group(function () {
    Route::get('/{section}',[AdminPreviewController::class,'index'])->name('admin.preview.index');
    Route::post('/{section}',[AdminPreviewController::class,'save'])->name('admin.preview.save');
});
