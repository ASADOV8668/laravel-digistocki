<?php

namespace App\Http\Requests\Admin;

use App\Support\MobileNumber;
use App\Support\PersianDigits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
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
            'name' => $firstName !== '' && $lastName !== '' ? $firstName.' '.$lastName : $this->input('name'),
            'mobile' => MobileNumber::normalize($this->input('mobile')),
            'national_id' => PersianDigits::toEnglish($this->input('national_id')),
            'is_active' => $this->boolean('is_active'),
            'can_post_listings' => $this->boolean('can_post_listings'),
            'can_delete_attributes' => $this->boolean('can_delete_attributes'),
        ]);
    }

    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => ['required_without_all:first_name,last_name', 'string', 'min:2', 'max:120'],
            'first_name' => ['required_without:name', 'string', 'min:1', 'max:60'],
            'last_name' => ['required_without:name', 'string', 'min:1', 'max:60'],
            'mobile' => ['required', 'regex:/^09\d{9}$/', Rule::unique('users', 'mobile')->ignore($user)],
            'national_id' => ['nullable', 'digits:10', Rule::unique('users', 'national_id')->ignore($user)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in(array_keys(\App\Models\User::ADMINISTRABLE_ROLES))],
            'is_active' => ['boolean'],
            'can_post_listings' => ['boolean'],
            'can_delete_attributes' => ['boolean'],
            'listing_import_parser_id' => ['nullable', 'integer', Rule::exists('listing_import_parsers', 'id')->where(fn ($query) => $query
                ->where(fn ($allowed) => $allowed->where('is_active', true)->orWhere('id', $user?->listing_import_parser_id)))],
            'listing_import_parser_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('listing_import_parsers', 'id')->where(fn ($query) => $query
                    ->where(fn ($allowed) => $allowed->where('is_active', true)->orWhere('id', $user?->listing_import_parser_id))),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'first_name.required_without' => 'نام را وارد کنید.',
            'last_name.required_without' => 'نام خانوادگی را وارد کنید.',
            'mobile.required' => 'شماره موبایل الزامی است.',
            'mobile.regex' => 'شماره موبایل باید شامل ۱۱ رقم و با ۰۹ شروع شود.',
        ];
    }
}
