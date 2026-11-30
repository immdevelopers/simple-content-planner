<?php

namespace App\Http\Requests;

class UpdateBrandRequest extends StoreBrandRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('brand')) ?? false;
    }
}
