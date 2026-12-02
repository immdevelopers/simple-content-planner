<?php

namespace App\Http\Requests;

use App\Services\DriveChunkUploadService;
use Illuminate\Validation\Rule;

class DriveChunkRequest extends DriveRequest
{
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(['asset', 'thumbnail', 'attachment'])],
            'name' => ['required', 'string', 'max:240'],
            'size' => ['required', 'integer', 'min:1', 'max:'.(config('drive.file_max_kb') * 1024)],
            'count' => ['required', 'integer', 'min:1', 'max:128'],
            'index' => ['required', 'integer', 'min:0', 'max:127'],
            'chunk' => ['required', 'file', 'max:'.(DriveChunkUploadService::CHUNK_BYTES / 1024)],
        ];
    }
}
