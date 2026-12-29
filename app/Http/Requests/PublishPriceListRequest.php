<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PublishPriceListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', \App\Models\PriceList::class) === true;
    }

    public function rules(): array
    {
        $maximum = max(1, (int) config('price_lists.max_rows', 100));

        return [
            'preview_token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'request_key' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'rows' => ['required', 'array', 'min:1', 'max:'.$maximum],
            'rows.*.enabled' => ['nullable', 'boolean'],
            'rows.*.manual' => ['nullable', 'boolean'],
            'rows.*.model_id' => ['nullable', 'integer', 'exists:phone_models,id'],
            'rows.*.model_name' => ['nullable', 'string', 'max:180'],
            'rows.*.color' => ['nullable', 'string', 'max:100'],
            'rows.*.storage' => ['nullable', 'string', 'max:32'],
            'rows.*.ram' => ['nullable', 'string', 'max:32'],
            'rows.*.battery_health' => ['nullable', 'integer', 'between:0,100'],
            'rows.*.condition' => ['nullable', 'in:new,used,unknown'],
            'rows.*.price_toman' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'rows.*.price_confirmed' => ['nullable', 'boolean'],
            'rows.*.availability' => ['nullable', 'in:available,unavailable,unknown'],
            'rows.*.description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
