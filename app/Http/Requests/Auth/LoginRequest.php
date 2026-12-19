<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\MobileNumber;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'username' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'mobile' => ['nullable', 'string', 'regex:/^09\d{9}$/'],
            'password' => ['nullable', 'string'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $mobile = MobileNumber::normalizeLocal($this->input('mobile'));
        $identifier = trim((string) ($mobile ?? $this->input('email') ?? $this->input('username') ?? $this->input('login')));
        $this->merge(['mobile' => $mobile, 'username' => $identifier]);
    }

    public function messages(): array
    {
        return [
            'username.required' => 'نام کاربری را وارد کنید.',
        ];
    }

    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();
        $identifier = $this->string('username')->toString();
        $hasUsername = Schema::hasColumn('users', 'username');
        $user = User::query()
            ->where(function ($query) use ($identifier, $hasUsername) {
                $query->where('mobile', $identifier)->orWhere('email', $identifier);
                if ($hasUsername) {
                    $query->orWhere('username', $identifier);
                }
            })
            ->first();
        $inactiveAccount = User::query()
            ->whereKey($user?->id)
            ->where('is_active', false)
            ->exists();

        if (! $user || ! $user->is_active || ! auth()->attempt(['id' => $user->id, 'password' => $this->string('password')->toString()], $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                $inactiveAccount ? 'username' : 'password' => $inactiveAccount ? 'این حساب کاربری غیرفعال است.' : 'نام کاربری یا رمز عبور صحیح نیست.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));
        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages(['username' => trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)])]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('username')->toString()).'|'.$this->ip());
    }
}
