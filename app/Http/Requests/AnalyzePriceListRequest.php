<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AnalyzePriceListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', \App\Models\PriceList::class) === true;
    }

    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'min:10', 'max:'.max(1000, (int) config('price_lists.max_text_length', 40000))],
            'title' => ['nullable', 'string', 'max:160'],
            'store_id' => ['required', 'integer', 'exists:seller_stores,id'],
        ];
    }
}
