<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MobileOtpService;
use App\Services\SystemOptions;
use App\Support\MobileNumber;
use App\Support\PersianDigits;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(Request $request, SystemOptions $options): View
    {
        $step = $request->session()->has('registration_mobile_verified') ? 'profile' : ($request->session()->has('registration_mobile') ? 'otp' : 'profile');

        return view('auth.register', [
            'registrationMode' => $options->registrationMode(),
            'step' => $step,
            'mobile' => $request->session()->get('registration_mobile_verified', $request->session()->get('registration_mobile')),
            'otpExpiresAt' => $request->session()->get('registration_otp_expires_at'),
        ]);
    }

    public function changeMobile(Request $request): RedirectResponse
    {
        $request->session()->forget(['registration_mobile', 'registration_otp_expires_at', 'registration_otp_sent_at']);

        return redirect()->route('register')->with('status', 'شماره تماس را ویرایش کنید تا کد تأیید جدید ارسال شود.');
    }

    public function store(Request $request, MobileOtpService $otpService): RedirectResponse|JsonResponse
    {
        $inlineOtpSubmission = $request->session()->has('registration_mobile') && $request->filled('otp');
        if (! $request->session()->has('registration_mobile_verified') && ! $inlineOtpSubmission) {
            $request->merge(['mobile' => MobileNumber::normalizeLocal($request->input('mobile'))]);
            $validated = $request->validate(
                ['mobile' => ['required', 'regex:/^09\d{9}$/']],
                ['mobile.regex' => 'شماره موبایل باید دقیقاً ۱۱ رقم و با ۰۹ شروع شود؛ استفاده از ۹۸ یا + مجاز نیست.']
            );
            if (User::query()->where('mobile', $validated['mobile'])->exists()) {
                if ($request->expectsJson()) {
                    return response()->json(['errors' => ['mobile' => ['این شماره قبلاً ثبت شده است؛ وارد شوید.']]], 422);
                }
                return redirect()->route('login')->withErrors(['mobile' => 'این شماره قبلاً ثبت شده است؛ وارد شوید.']);
            }

            $profile = null;
            if ($request->filled('name') || $request->filled('last_name') || $request->filled('username') || $request->filled('password')) {
                $profile = $request->validate([
                    'name' => ['required', 'string', 'max:255'],
                    'last_name' => ['required', 'string', 'max:255'],
                    'national_id' => ['nullable', 'digits:10', Rule::unique(User::class, 'national_id')],
                    'email' => ['nullable', 'email', 'max:255', Rule::unique(User::class, 'email')],
                    'password' => ['required', 'confirmed', 'string', 'min:8'],
                ]);
            }

            $otp = $otpService->issue($validated['mobile'], 'register');
            if (! $otp) {
                $message = 'پیامک ارسال نشد؛ لطفاً بعداً دوباره تلاش کنید.';
                if ($request->expectsJson()) {
                    return response()->json(['errors' => ['mobile' => [$message]]], 503);
                }
                return back()->withErrors(['mobile' => $message])->withInput($request->except(['password', 'password_confirmation', 'otp']));
            }

            if ($profile !== null) {
                $request->session()->put('registration_pending_profile', [
                    'name' => $profile['name'],
                    'last_name' => $profile['last_name'],
                    'national_id' => $profile['national_id'] ?? null,
                    'email' => $profile['email'] ?? null,
                    'password' => Crypt::encryptString($profile['password']),
                ]);
            } else {
                $request->session()->forget('registration_pending_profile');
            }

            $request->session()->put([
                'registration_mobile' => $validated['mobile'],
                'registration_otp_expires_at' => $otp->expires_at->timestamp,
                'registration_otp_sent_at' => now()->timestamp,
            ]);

            if ($request->expectsJson()) {
                $request->session()->flash('status', 'کد تأیید ثبت‌نام به موبایل شما ارسال شد.');
                return response()->json(['redirect' => route('register')]);
            }

            return redirect()->route('register')->withInput($request->except(['password', 'password_confirmation', 'otp']))->with('status', 'کد تأیید ثبت‌نام به موبایل شما ارسال شد.');
        }

        if ($request->session()->has('registration_mobile') && $request->filled('otp')) {
            $request->merge(['otp' => PersianDigits::toEnglish((string) $request->input('otp'))]);
            $otpData = $request->validate(['otp' => ['required', 'digits_between:5,6']]);
            $mobile = $request->session()->get('registration_mobile');
            if (! $otpService->verify($mobile, 'register', $otpData['otp'])) {
                return back()->withErrors(['otp' => 'کد واردشده نادرست یا منقضی شده است.']);
            }

            if ($request->session()->has('registration_pending_profile')) {
                return $this->completePendingRegistration($request, $mobile);
            }

            $request->session()->put('registration_mobile_verified', $mobile);
            $request->session()->forget(['registration_mobile', 'registration_otp_expires_at', 'registration_otp_sent_at']);
        }

        $pending = $request->session()->get('registration_pending_profile', []);
        $hasPendingProfile = isset($pending['name'], $pending['last_name'], $pending['password']);
        $newCredentialFlow = $request->filled('username') || $hasPendingProfile;
        $validated = $request->validate([
            'name' => [$hasPendingProfile ? 'nullable' : 'required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'alpha_dash', 'min:3', 'max:50', Rule::unique(User::class, 'username')],
            'last_name' => [$hasPendingProfile ? 'nullable' : ($newCredentialFlow ? 'required' : 'nullable'), 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'invite_code' => ['nullable', 'string', 'max:100'],
            'national_id' => ['nullable', 'digits:10', Rule::unique(User::class, 'national_id')],
            'password' => [$hasPendingProfile ? 'nullable' : ($newCredentialFlow ? 'required' : 'nullable'), 'confirmed', 'string', 'min:8'],
        ]);
        $mobile = $request->session()->get('registration_mobile_verified');
        $pending = $request->session()->pull('registration_pending_profile', []);
        $username = $validated['username'] ?? ($pending['username'] ?? 'user_'.$mobile);
        $password = $validated['password'] ?? (isset($pending['password']) ? Crypt::decryptString($pending['password']) : Str::random(40));
        $user = User::create([
            ...User::personalNameAttributes($validated['name'] ?? ($pending['name'] ?? 'کاربر'), $validated['last_name'] ?? ($pending['last_name'] ?? null)),
            'username' => $username,
            'email' => $validated['email'] ?? null,
            'mobile' => $mobile,
            'national_id' => $validated['national_id'] ?? null,
            'password' => Hash::make($password),
            'password_set_at' => $newCredentialFlow ? now() : null,
            'mobile_verified_at' => now(),
        ]);

        event(new Registered($user));
        Auth::login($user);
        $request->session()->put('password_setup_available', true);
        $request->session()->forget(['registration_mobile', 'registration_mobile_verified', 'registration_otp_expires_at', 'registration_otp_sent_at']);
        $request->session()->regenerate();

        return redirect()->route('home');
    }

    public function verifyOtp(Request $request, MobileOtpService $otpService): RedirectResponse
    {
        $request->merge(['mobile' => MobileNumber::normalizeLocal($request->input('mobile'))]);
        $request->merge(['otp' => PersianDigits::toEnglish((string) $request->input('otp'))]);
        $validated = $request->validate(
            ['mobile' => ['required', 'regex:/^09\d{9}$/'], 'otp' => ['required', 'digits_between:5,6']],
            [
                'mobile.regex' => 'شماره موبایل باید دقیقاً ۱۱ رقم و با ۰۹ شروع شود؛ استفاده از ۹۸ یا + مجاز نیست.',
                'otp.digits_between' => 'کد تأیید باید ۵ رقم باشد.',
            ]
        );
        abort_unless($request->session()->get('registration_mobile') === $validated['mobile'], 422, 'درخواست OTP معتبر نیست.');

        if (! $otpService->verify($validated['mobile'], 'register', $validated['otp'])) {
            return back()->withErrors(['otp' => 'کد واردشده نادرست یا منقضی شده است.']);
        }

        if ($request->session()->has('registration_pending_profile')) {
            return $this->completePendingRegistration($request, $validated['mobile']);
        }

        $request->session()->put('registration_mobile_verified', $validated['mobile']);
        $request->session()->forget(['registration_mobile', 'registration_otp_expires_at', 'registration_otp_sent_at']);

        return redirect()->route('register');
    }

    private function completePendingRegistration(Request $request, string $mobile): RedirectResponse
    {
        $pending = $request->session()->pull('registration_pending_profile', []);
        abort_unless(isset($pending['name'], $pending['last_name'], $pending['password']), 422, 'اطلاعات ثبت‌نام پیدا نشد.');

        $user = User::create([
            ...User::personalNameAttributes($pending['name'], $pending['last_name']),
            'username' => $pending['username'] ?? 'user_'.$mobile,
            'email' => $pending['email'] ?? null,
            'national_id' => $pending['national_id'] ?? null,
            'mobile' => $mobile,
            'password' => Hash::make(Crypt::decryptString($pending['password'])),
            'password_set_at' => now(),
        ]);
        $user->forceFill(['mobile_verified_at' => now()])->save();

        event(new Registered($user));
        Auth::login($user);
        $request->session()->put('password_setup_available', true);
        $request->session()->forget(['registration_mobile', 'registration_mobile_verified', 'registration_otp_expires_at', 'registration_otp_sent_at']);
        $request->session()->regenerate();

        return redirect()->route('home');
    }

    public function resendOtp(Request $request, MobileOtpService $otpService): RedirectResponse
    {
        $mobile = $request->session()->get('registration_mobile');

        if (! is_string($mobile) || $mobile === '') {
            return redirect()->route('register')->withErrors(['mobile' => 'فرآیند ثبت‌نام را از ابتدا شروع کنید.']);
        }

        $lastSentAt = (int) $request->session()->get('registration_otp_sent_at', 0);
        if ($lastSentAt > now()->timestamp - 60) {
            return back()->withErrors(['otp' => 'ارسال مجدد کد فقط هر یک دقیقه امکان‌پذیر است.']);
        }

        $otp = $otpService->issue($mobile, 'register');
        if (! $otp) {
            return back()->withErrors(['otp' => 'پیامک ارسال نشد؛ لطفاً بعداً دوباره تلاش کنید.']);
        }

        $request->session()->put([
            'registration_otp_expires_at' => $otp->expires_at->timestamp,
            'registration_otp_sent_at' => now()->timestamp,
        ]);

        return redirect()->route('register')->withInput($request->except(['password', 'password_confirmation', 'otp']))->with('status', 'کد تأیید جدید به موبایل شما ارسال شد.');
    }
}
