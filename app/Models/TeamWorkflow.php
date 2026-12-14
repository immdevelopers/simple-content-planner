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
        'archive' => 'Jadwal diarsipkan',
        'restore' => 'Jadwal dipulihkan',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['brief_due_at' => 'datetime', 'production_due_at' => 'datetime', 'brief_due_auto' => 'boolean',
            'production_due_auto' => 'boolean', 'publications' => 'array'];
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
        $plan = $this->plan;
        if (! $plan) {
            return null;
        }

        return match ($this->responsibility()) {
            'writer_id' => $this->brief_due_at ?? self::scheduledAt($plan)->subDays(2),
            'producer_id' => $this->production_due_at ?? self::scheduledAt($plan)->subDay(),
            'uploader_id' => self::scheduledAt($plan),
            default => null,
        };
    }

    public static function scheduledAt(ContentPlan $plan): Carbon
    {
        return Carbon::parse($plan->posting_date->toDateString().' '.($plan->posting_time ?: '23:59'), 'Asia/Jakarta');
    }

    /** SQL counterpart of dueAt(), for ordering and filtering without hydrating the backlog. */
    public static function dueSql(): string
    {
        $zoneMinutes = (int) ((now(config('app.timezone'))->offset - now('Asia/Jakarta')->offset) / 60);
        $schedule = "COALESCE(NULLIF(content_plans.posting_time, ''), '23:59:00')";
        $offset = static function (int $days) use ($schedule, $zoneMinutes): string {
            $minutes = $zoneMinutes - $days * 1440;

            return (new self)->getConnection()->getDriverName() === 'sqlite'
                ? "datetime(SUBSTR(content_plans.posting_date, 1, 10) || ' ' || $schedule, '$minutes minutes')"
                : "TIMESTAMPADD(MINUTE, $minutes, TIMESTAMP(content_plans.posting_date, $schedule))";
        };

        return "CASE WHEN team_workflows.stage = 'brief' THEN COALESCE(team_workflows.brief_due_at, ".$offset(2).")
            WHEN team_workflows.stage IN ('queued', 'production', 'materials') THEN COALESCE(team_workflows.production_due_at, ".$offset(1).")
            WHEN team_workflows.stage = 'ready' THEN ".$offset(0).' END';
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
