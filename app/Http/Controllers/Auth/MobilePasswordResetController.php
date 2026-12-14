<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MobileOtpService;
use App\Support\MobileNumber;
use App\Support\PersianDigits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class MobilePasswordResetController extends Controller
{
    public function create(Request $request): View
    {
        return view('auth.forgot-password', ['step' => $request->session()->has('password_reset_mobile') ? 'otp' : 'mobile']);
    }

    public function changeMobile(Request $request): RedirectResponse
    {
        $request->session()->forget(['password_reset_mobile', 'password_reset_verified']);

        return redirect()->route('password.request')->with('status', 'شماره تماس را ویرایش کنید تا کد تأیید جدید ارسال شود.');
    }

    public function send(Request $request, MobileOtpService $otpService): RedirectResponse
    {
        $request->merge(['mobile' => MobileNumber::normalizeLocal($request->input('mobile'))]);
        $data = $request->validate(['mobile' => ['required', 'regex:/^09\d{9}$/']]);
        if (! User::query()->where('mobile', $data['mobile'])->where('is_active', true)->exists()) {
            return redirect()->route('register')
                ->withInput(['mobile' => $data['mobile']])
                ->withErrors(['mobile' => 'شماره در سامانه ثبت نشده، ابتدا ثبت نام کنید.']);
        }
        $otp = $otpService->issue($data['mobile'], 'password_reset');
        if (! $otp) return back()->withErrors(['mobile' => 'پیامک ارسال نشد؛ لطفاً بعداً دوباره تلاش کنید.']);
        $request->session()->put('password_reset_mobile', $data['mobile']);
        return back()->with('status', 'کد تأیید بازیابی رمز عبور ارسال شد.');
    }

    public function verify(Request $request, MobileOtpService $otpService): RedirectResponse
    {
        $request->merge(['otp' => PersianDigits::toEnglish((string) $request->input('otp'))]);
        $data = $request->validate(['otp' => ['required', 'digits_between:5,6']]);
        $mobile = $request->session()->get('password_reset_mobile');
        if (! is_string($mobile) || ! $otpService->verify($mobile, 'password_reset', $data['otp'])) {
            return back()->withErrors(['otp' => 'کد واردشده نادرست یا منقضی شده است.']);
        }
        $request->session()->put('password_reset_verified', true);
        return redirect()->route('password.reset.mobile');
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->session()->get('password_reset_verified') === true, 422, 'درخواست معتبر نیست.');
        $data = $request->validate(['password' => ['required', 'confirmed', 'string', 'min:8', 'regex:/[a-z]/', 'regex:/[A-Z]/', 'regex:/\d/']]);
        $user = User::query()
            ->where('mobile', $request->session()->get('password_reset_mobile'))
            ->where('is_active', true)
            ->firstOrFail();
        $user->forceFill(['password' => Hash::make($data['password']), 'password_set_at' => now(), 'remember_token' => null])->save();
        $request->session()->forget(['password_reset_mobile', 'password_reset_verified']);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('home')->with('status', 'رمز عبور با موفقیت تغییر کرد و وارد حساب شدید.');
    }
}
