<?php

namespace App\Http\Requests\Admin;

use App\Support\MobileNumber;
use App\Support\PersianDigits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessAdminArea('users') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $firstName = trim((string) $this->input('first_name', ''));
        $lastName = trim((string) $this->input('last_name', ''));

        $this->merge([
            'name' => $firstName !== '' || $lastName !== '' ? trim($firstName.' '.$lastName) : $this->input('name'),
            'mobile' => MobileNumber::normalize($this->input('mobile')),
            'national_id' => PersianDigits::toEnglish($this->input('national_id')),
            'is_active' => $this->boolean('is_active'),
            'can_post_listings' => $this->boolean('can_post_listings'),
            'can_delete_attributes' => $this->boolean('can_delete_attributes'),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required_without_all:first_name,last_name', 'string', 'min:2', 'max:120'],
            'first_name' => ['required_without:name', 'string', 'min:1', 'max:60'],
            'last_name' => ['required_without:name', 'string', 'min:1', 'max:60'],
            'mobile' => ['required', 'regex:/^09\d{9}$/', 'unique:users,mobile'],
            'national_id' => ['nullable', 'digits:10', 'unique:users,national_id'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in(array_keys(\App\Models\User::ADMINISTRABLE_ROLES))],
            'is_active' => ['boolean'],
            'can_post_listings' => ['boolean'],
            'can_delete_attributes' => ['boolean'],
            'listing_import_parser_id' => ['nullable', 'integer', Rule::exists('listing_import_parsers', 'id')->where('is_active', true)],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'نام کاربر را وارد کنید.',
            'first_name.required_without' => 'نام را وارد کنید.',
            'last_name.required_without' => 'نام خانوادگی را وارد کنید.',
            'mobile.required' => 'شماره موبایل الزامی است.',
            'mobile.regex' => 'شماره موبایل باید با فرمت ۰۹xxxxxxxxx باشد.',
            'mobile.unique' => 'این شماره موبایل قبلاً ثبت شده است.',
            'national_id.digits' => 'کد ملی باید ۱۰ رقم باشد.',
            'national_id.unique' => 'این کد ملی قبلاً ثبت شده است.',
            'password.min' => 'رمز عبور باید حداقل ۸ کاراکتر باشد.',
            'password.confirmed' => 'تکرار رمز عبور صحیح نیست.',
        ];
    }
}
