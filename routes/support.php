<?php

use App\Http\Controllers\Admin\SupportController as AdminSupportController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\User\SupportController;
use App\Models\Support\Ticket;
use Illuminate\Support\Facades\Route;

Route::prefix('support')->name('support.')->group(function () {
    Route::get('/', [SupportController::class, 'index'])->name('index');
    Route::get('/articles/{article}', [SupportController::class, 'article'])->name('articles.show');
    Route::get('/articles/{article}/files/{field}', [SupportController::class, 'articleFile'])
        ->whereIn('field', ['cover', 'inline_image', 'attachment'])->name('articles.file');

    Route::middleware(['auth', 'active'])->group(function () {
        Route::post('/articles/{article}/vote', [SupportController::class, 'vote'])->middleware('throttle:30,1')->name('articles.vote');
        Route::prefix('tickets')->name('tickets.')->controller(SupportTicketController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
            Route::get('/{ticket}', 'show')->name('show');
            Route::post('/{ticket}/replies', 'reply')->middleware('throttle:30,1')->name('reply');
            Route::get('/{ticket}/files/{message}', 'attachment')->whereNumber('message')->name('file');
        });
    });
});

Route::prefix('admin/support')->name('admin.support.')->middleware(['auth', 'active'])->group(function () {
    Route::prefix('tickets')->name('tickets.')->middleware('can:workQueue,'.Ticket::class)->controller(SupportTicketController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{ticket}', 'show')->name('show');
        Route::patch('/{ticket}', 'update')->name('update');
        Route::post('/{ticket}/replies', 'reply')->name('reply');
        Route::get('/{ticket}/files/{message}', 'attachment')->whereNumber('message')->name('file');
    });

    Route::middleware('admin')->controller(AdminSupportController::class)->group(function () {
        Route::get('/reports', 'reports')->name('reports');
        Route::get('/settings', 'settings')->name('settings');
        Route::patch('/settings', 'updateSettings')->name('settings.update');
        Route::patch('/settings/operators/{operator}', 'updateOperator')->name('settings.operators.update');
        Route::get('/articles/{article}/preview', 'preview')->name('articles.preview');
        Route::get('/articles/{article}/files/{field}', 'articleFile')
            ->whereIn('field', ['cover', 'inline_image', 'attachment'])->name('articles.file');

        Route::prefix('{section}')->where(['section' => 'categories|articles|faqs|replies'])->name('content.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'form')->name('create');
            Route::post('/', 'save')->name('store');
            Route::get('/{id}/edit', 'form')->whereNumber('id')->name('edit');
            Route::patch('/{id}', 'save')->whereNumber('id')->name('update');
            Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
        });
    });
});
