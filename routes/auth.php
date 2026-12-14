<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\MobilePasswordResetController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:5,1');
    Route::post('register/change-mobile', [RegisteredUserController::class, 'changeMobile'])->name('register.mobile.change');
    Route::post('register/otp/resend', [RegisteredUserController::class, 'resendOtp'])->middleware('throttle:5,1')->name('register.otp.resend');
    Route::post('register/otp/verify', [RegisteredUserController::class, 'verifyOtp'])->middleware('throttle:10,1')->name('register.otp.verify');

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);
    Route::post('login/otp', [AuthenticatedSessionController::class, 'requestOtp'])->middleware('throttle:5,1')->name('login.otp.request');
    Route::post('login/otp/verify', [AuthenticatedSessionController::class, 'verifyOtp'])->middleware('throttle:10,1')->name('login.otp.verify');

    Route::get('forgot-password', [MobilePasswordResetController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::post('forgot-password/otp', [MobilePasswordResetController::class, 'send'])->middleware('throttle:5,1')->name('password.mobile.otp');
    Route::post('forgot-password/change-mobile', [MobilePasswordResetController::class, 'changeMobile'])->name('password.mobile.change');
    Route::post('forgot-password/otp/verify', [MobilePasswordResetController::class, 'verify'])->middleware('throttle:10,1')->name('password.mobile.otp.verify');
    Route::get('reset-password-mobile', [MobilePasswordResetController::class, 'create'])->name('password.reset.mobile');
    Route::post('reset-password-mobile', [MobilePasswordResetController::class, 'update'])->name('password.reset.mobile.update');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

});

Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');
