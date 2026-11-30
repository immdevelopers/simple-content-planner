<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DriveFolder extends Model
{
    protected $fillable = ['brand_id', 'parent_id', 'created_by', 'name'];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function packages(): HasMany
    {
        return $this->hasMany(DrivePackage::class, 'folder_id');
    }

    public function browserUrl(): string
    {
        return route('brands.index', ['tab' => 'drive', 'drive_brand' => $this->brand_id, 'drive_folder' => $this->id]);
    }
}
