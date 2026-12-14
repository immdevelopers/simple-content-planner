<?php

namespace App\Models;

use App\Services\DrivePlannerSelection;
use Database\Factories\ContentPlanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class ContentPlan extends Model
{
    /** @use HasFactory<ContentPlanFactory> */
    use HasFactory;

    use SoftDeletes;

    public const TYPES = ['carousel', 'reels', 'single', 'story'];

    protected static function booted(): void
    {
        static::updated(function (self $plan): void {
            if (! $plan->wasChanged(['headline', 'type', 'posting_date', 'posting_time', 'platforms'])) {
                return;
            }
            $metadata = DrivePlannerSelection::metadata($plan);
            if ($plan->wasChanged('type')) {
                $metadata += ['status' => 'draft', 'ready_by' => null, 'ready_at' => null];
            }
            $packages = $plan->drivePackages()->where('brand_id', $plan->brand_id);
            if (TeamWorkflow::enabled()) {
                $packages->whereKey($plan->teamWorkflow()->value('package_id'));
            }
            foreach ($packages->lockForUpdate()->get() as $package) {
                $package->update($metadata);
            }
        });
    }

    public function drivePackages(): HasMany
    {
        return $this->hasMany(DrivePackage::class);
    }

    public function teamWorkflow(): HasOne
    {
        return $this->hasOne(TeamWorkflow::class);
    }

    public function teamStage(): string
    {
        return $this->teamWorkflow?->stage ?? ($this->is_made ? 'review' : 'brief');
    }

    public function teamUrl(): string
    {
        return route('team.show', $this);
    }

    public function requiresArchive(): bool
    {
        $work = $this->teamWorkflow;

        return $this->trashed() || $this->drivePackages()->exists()
            || ($work && ($work->stage !== 'brief' || $work->version > 1));
    }

    protected $fillable = [
        'posting_date',
        'posting_time',
        'type',
        'platforms',
        'headline',
        'detail_html',
        'note_html',
        'document_link',
        'is_made',
    ];

    protected $appends = ['type_label', 'formatted_schedule', 'image_count'];

    protected function casts(): array
    {
        return [
            'posting_date' => 'date',
            'platforms' => 'array',
            'is_made' => 'boolean',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ContentImage::class)->orderBy('sort_order');
    }

    public function scopeForMonth(Builder $query, int $year, int $month): Builder
    {
        $start = sprintf('%04d-%02d-01', $year, $month);
        $end = date('Y-m-d', strtotime($start.' +1 month'));

        return $query->where('posting_date', '>=', $start)
            ->where('posting_date', '<', $end);
    }

    public function scopeOfType(Builder $query, ?string $type): Builder
    {
        return $query->when($type && $type !== 'semua', fn (Builder $builder) => $builder->where('type', $type));
    }

    protected function typeLabel(): Attribute
    {
        return Attribute::get(function (): string {
            $catalogType = $this->relationLoaded('brand') && $this->brand->relationLoaded('contentTypes')
                ? $this->brand->contentTypes->firstWhere('slug', $this->type)
                : null;

            return $catalogType?->name ?? match ($this->type) {
                'carousel' => 'Carousel',
                'reels' => 'Reels',
                'single' => 'Single post',
                'story' => 'Story',
                default => Str::headline($this->type),
            };
        });
    }

    protected function formattedSchedule(): Attribute
    {
        return Attribute::get(function (): string {
            $date = $this->posting_date?->locale('id')->translatedFormat('D, d F Y') ?? '-';

            return trim($date.($this->posting_time ? ' · '.substr((string) $this->posting_time, 0, 5) : ''));
        });
    }

    protected function imageCount(): Attribute
    {
        return Attribute::get(fn () => $this->relationLoaded('images') ? $this->images->count() : $this->images()->count());
    }
}
