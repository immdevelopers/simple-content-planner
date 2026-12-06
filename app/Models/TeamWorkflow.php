<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class TeamWorkflow extends Model
{
    public const LABELS = [
        'brief' => 'Brief dalam proses',
        'queued' => 'Siap diproduksi',
        'production' => 'Sedang diproduksi',
        'materials' => 'Menyiapkan materi',
        'ready' => 'Siap tayang',
        'published' => 'Sudah tayang',
        'review' => 'Perlu ditinjau',
    ];

    public const ROLES = ['writer_id' => 'copywriter', 'producer_id' => 'pic', 'uploader_id' => 'uploader'];

    public const OWNER_STAGES = [
        'writer_id' => ['brief'],
        'producer_id' => ['queued', 'production', 'materials'],
        'uploader_id' => ['ready'],
    ];

    public const EVENT_LABELS = [
        'assign' => 'Penugasan diperbarui',
        'send' => 'Brief dikirim',
        'start' => 'Produksi dimulai',
        'brief_revision' => 'Brief dikembalikan',
        'produced' => 'Produksi selesai',
        'package' => 'Paket dibuat',
        'handoff' => 'Materi diserahkan',
        'asset_revision' => 'Materi dikembalikan',
        'publish' => 'Platform dikonfirmasi tayang',
        'correct_publication' => 'Catatan tayang dikoreksi',
        'schedule' => 'Jadwal diubah',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['brief_due_at' => 'datetime', 'production_due_at' => 'datetime', 'publications' => 'array'];
    }

    public static function enabled(): bool
    {
        return (bool) config('team.enabled');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ContentPlan::class, 'content_plan_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(DrivePackage::class, 'package_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploader_id');
    }

    public function responsibility(): ?string
    {
        foreach (self::OWNER_STAGES as $field => $stages) {
            if (in_array($this->stage, $stages, true)) {
                return $field;
            }
        }

        return null;
    }

    public function dueAt(): ?CarbonInterface
    {
        return match ($this->responsibility()) {
            'writer_id' => $this->brief_due_at ?? Carbon::parse($this->plan->posting_date->toDateString().' '.($this->plan->posting_time ?: '23:59'), 'Asia/Jakarta')->subDays(2),
            'producer_id' => $this->production_due_at,
            'uploader_id' => $this->plan->posting_time ? Carbon::parse($this->plan->posting_date->toDateString().' '.$this->plan->posting_time, 'Asia/Jakarta') : null,
            default => null,
        };
    }

    public function isAssigned(User $user, string $field): bool
    {
        return $user->is_active && ($user->isSuperAdmin() || ($user->role === self::ROLES[$field] && (int) $this->{$field} === $user->id));
    }

    public function actionUrl(User $user): ?string
    {
        if ($user->role === 'uploader' && $this->isAssigned($user, 'uploader_id')
            && in_array($this->stage, ['ready', 'published'], true)) {
            return $this->package?->browserUrl();
        }
        if ($user->role === 'pic' && in_array($this->stage, ['production', 'materials'], true)
            && $this->package && $user->can('update', $this->package)) {
            return $this->package->preparationUrl();
        }

        return $user->can('view', $this->plan) ? $this->plan->teamUrl() : null;
    }

    public function actionLabel(): string
    {
        return match ($this->stage) {
            'brief' => 'Lanjutkan brief',
            'queued' => 'Buka brief',
            'production' => 'Lanjutkan produksi',
            'materials' => 'Siapkan materi',
            'ready' => 'Buka materi',
            default => 'Lihat tugas',
        };
    }
}
