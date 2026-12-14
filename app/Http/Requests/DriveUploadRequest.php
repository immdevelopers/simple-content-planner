<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class DriveUploadRequest extends DriveRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['drive_action' => 'files']);
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(['asset', 'thumbnail', 'attachment'])],
            'upload_token' => ['nullable', 'uuid'],
            'files' => ['required', 'array', 'min:1', 'max:'.($this->input('kind') === 'thumbnail' || $this->filled('upload_token') ? 1 : config('drive.max_files'))],
            'files.*' => self::fileRules($this->input('kind', 'asset')),
        ];
    }

    public static function fileRules(mixed $kind): array
    {
        return ['required', 'file', 'max:'.config('drive.file_max_kb'), Rule::when($kind === 'thumbnail', ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:max_width=8000,max_height=8000'])];
    }

    public function messages(): array
    {
        return ['files.required' => 'Pilih file yang akan diunggah.', 'files.*.max' => 'File terlalu besar. Maksimal 512 MB, atau 10 MB untuk thumbnail.', 'files.*.mimes' => 'Thumbnail harus JPG, PNG, atau WebP.'];
    }
}
