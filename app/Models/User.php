<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'is_active', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    public const ROLES = ['super_admin' => 'Super Admin', 'copywriter' => 'Copywriter', 'pic' => 'PIC Konten', 'uploader' => 'Uploader'];

    public function canManageDrive(): bool
    {
        return $this->is_active && in_array($this->role, ['super_admin', 'pic'], true);
    }

    public function canDownloadDrive(): bool
    {
        return $this->is_active && in_array($this->role, ['super_admin', 'pic', 'uploader'], true);
    }

    public function canViewPlanner(): bool
    {
        return $this->is_active && isset(self::ROLES[$this->role]);
    }

    public function isSuperAdmin(): bool
    {
        return $this->is_active && $this->role === 'super_admin';
    }

    public function canWritePlanner(): bool
    {
        return $this->is_active && in_array($this->role, ['super_admin', 'copywriter'], true);
    }

    public function canCompleteContent(): bool
    {
        return $this->is_active && in_array($this->role, ['super_admin', 'pic'], true);
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? 'Belum diatur';
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function brands(): HasMany
    {
        return $this->hasMany(Brand::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }
}
