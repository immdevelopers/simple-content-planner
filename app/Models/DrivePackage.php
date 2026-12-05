<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DrivePackage extends Model
{
    public const TYPES = ['video' => 'Video / Reels', 'carousel' => 'Carousel', 'story' => 'Story', 'single' => 'Single image', 'other' => 'File lainnya'];

    protected $fillable = ['brand_id', 'folder_id', 'content_plan_id', 'created_by', 'ready_by', 'title', 'type', 'status', 'platforms', 'caption', 'instructions', 'posting_date', 'posting_time', 'ready_at'];

    protected function casts(): array
    {
        return ['platforms' => 'array', 'posting_date' => 'date', 'ready_at' => 'datetime'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(DriveFolder::class, 'folder_id');
    }

    public function contentPlan(): BelongsTo
    {
        return $this->belongsTo(ContentPlan::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function readyBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ready_by');
    }

    public function files(): HasMany
    {
        return $this->hasMany(DriveFile::class)->orderBy('position')->orderBy('id');
    }

    public function teamWorkflow(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TeamWorkflow::class, 'package_id');
    }

    public function browserUrl(): string
    {
        return route('brands.index', ['tab' => 'drive', 'drive_brand' => $this->brand_id, 'drive_package' => $this->id]);
    }

    public function preparationUrl(): string
    {
        return route('brands.index', ['tab' => 'upload', 'drive_brand' => $this->brand_id, 'drive_package' => $this->id]);
    }
}
