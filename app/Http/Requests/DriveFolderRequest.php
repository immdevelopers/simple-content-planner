<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class DriveFolderRequest extends DriveRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        $folder = $this->route('driveFolder');
        $brandId = $folder?->brand_id ?? $this->route('brand')->id;
        $parent = $folder ? $folder->parent_id : $this->input('parent_id');

        return [
            'name' => ['required', 'string', 'max:120', 'not_in:.,..', Rule::unique('drive_folders')->where('brand_id', $brandId)->where('parent_id', is_scalar($parent) ? $parent : null)->ignore($folder)],
            'parent_id' => [$folder ? 'prohibited' : 'nullable', 'integer', Rule::exists('drive_folders', 'id')->where('brand_id', $brandId)],
        ];
    }

    public function messages(): array
    {
        return ['name.unique' => 'Nama folder sudah dipakai di lokasi ini.', 'name.required' => 'Nama folder wajib diisi.'];
    }
}
