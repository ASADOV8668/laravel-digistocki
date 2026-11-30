<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\StoreListingRequest as BaseStoreListingRequest;

class StoreListingRequest extends BaseStoreListingRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessAdminArea('listings') ?? false;
    }

    public function rules(): array
    {
        return parent::rules() + [
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }
}
