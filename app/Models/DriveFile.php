<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriveFile extends Model
{
    protected $fillable = ['drive_package_id', 'uploaded_by', 'upload_token', 'upload_digest', 'path', 'original_name', 'mime_type', 'size', 'kind', 'position', 'label', 'notes'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'position' => 'integer'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(DrivePackage::class, 'drive_package_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function previewType(): ?string
    {
        if (in_array($this->mime_type, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'], true)) {
            return 'image';
        }
        if (in_array($this->mime_type, ['video/mp4', 'video/webm', 'video/quicktime', 'video/x-m4v'], true)) {
            return 'video';
        }
        if (in_array($this->mime_type, ['audio/mpeg', 'audio/mp4', 'audio/ogg', 'audio/wav', 'audio/x-wav'], true)) {
            return 'audio';
        }
        if ($this->mime_type === 'application/pdf') {
            return 'pdf';
        }
        if (str_starts_with($this->mime_type, 'text/') || $this->mime_type === 'image/svg+xml') {
            return 'text';
        }

        return null;
    }

    public function previewUrl(): string
    {
        return route('drive.files.preview', $this);
    }

    public function downloadUrl(): string
    {
        return route('drive.files.download', $this);
    }

    public function humanSize(): string
    {
        return $this->size >= 1048576 ? number_format($this->size / 1048576, 1).' MB' : number_format($this->size / 1024, 1).' KB';
    }
}
