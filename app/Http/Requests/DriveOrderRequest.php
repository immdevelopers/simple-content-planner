<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class DriveOrderRequest extends DriveRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['drive_action' => 'files']);
    }

    public function rules(): array
    {
        return ['items' => ['required', 'array', 'max:50'],
            'items.*.id' => ['required', 'integer', 'distinct', Rule::exists('drive_files', 'id')->where('drive_package_id', $this->route('drivePackage')->id)->whereNot('kind', 'thumbnail')],
            'items.*.position' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.kind' => ['required', Rule::in(['asset', 'attachment'])],
            'items.*.label' => ['nullable', 'string', 'max:120'], 'items.*.notes' => ['nullable', 'string', 'max:2000']];
    }
}
