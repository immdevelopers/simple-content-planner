<?php

namespace App\Http\Requests;

use App\Models\Brand;

class StoreBrandRequest extends PlannerFormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['form_kind' => 'brand']);
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
        if ($this->route('brand')) {
            $this->merge(['brand_id' => $this->route('brand')->id, '_method' => 'PUT']);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', Brand::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000'],
            'remove_logo' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama brand wajib diisi.',
            'logo.image' => 'Logo harus berupa gambar.',
            'logo.mimes' => 'Logo harus berformat JPG, PNG, atau WebP.',
            'logo.max' => 'Ukuran logo maksimal 2 MB.',
            'logo.dimensions' => 'Dimensi logo maksimal 6000 × 6000 piksel.',
        ];
    }
}
