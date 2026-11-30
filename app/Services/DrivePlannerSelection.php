<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\ContentPlan;
use Carbon\CarbonImmutable;

class DrivePlannerSelection
{
    public static function metadata(ContentPlan $plan): array
    {
        return [
            'title' => $plan->headline,
            'type' => match ($plan->type) {
                'reels', 'video' => 'video', 'carousel' => 'carousel', 'single' => 'single', 'story' => 'story', default => 'other'
            },
            'posting_date' => $plan->posting_date?->format('Y-m-d'),
            'posting_time' => $plan->posting_time,
            'platforms' => collect($plan->platforms)->filter()->keys()->values()->all(),
        ];
    }

    public function options(Brand $brand, ?string $requestedMonth = null): array
    {
        $months = $brand->contentPlans()->selectRaw('SUBSTR(posting_date, 1, 7) as planner_month')->distinct()->orderByDesc('planner_month')->pluck('planner_month');
        $current = now('Asia/Jakarta')->format('Y-m');
        $month = $requestedMonth ?? ($months->contains($current) ? $current : $months->first());
        $validMonth = is_string($month) && preg_match('/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/D', $month);
        $brand->loadMissing('contentTypes');
        $plans = $validMonth ? $brand->contentPlans()->forMonth((int) substr($month, 0, 4), (int) substr($month, 5, 2))
            ->orderBy('posting_date')->orderBy('posting_time')->orderBy('id')
            ->get(['id', 'brand_id', 'headline', 'type', 'posting_date', 'posting_time', 'platforms']) : collect();
        if ($validMonth && ! $months->contains($month)) {
            $months->prepend($month);
        }
        $folders = $brand->driveFolders()->orderBy('name')->get()->keyBy('id');
        $folderOptions = $folders->map(function ($folder) use ($folders) {
            $parts = [$folder->name];
            for ($parent = $folders->get($folder->parent_id); $parent && count($parts) < 8; $parent = $folders->get($parent->parent_id)) {
                array_unshift($parts, $parent->name);
            }

            return ['id' => $folder->id, 'label' => implode(' / ', $parts)];
        })->sortBy('label')->values();

        return [
            'brand' => ['id' => $brand->id, 'name' => $brand->name, 'store_url' => route('drive.packages.store', $brand)],
            'month' => $validMonth ? $month : '',
            'months' => $months->map(fn ($value) => ['value' => $value, 'label' => CarbonImmutable::createFromFormat('!Y-m', $value)->locale('id')->translatedFormat('F Y')])->values(),
            'plans' => $plans->map(function (ContentPlan $plan) use ($brand) {
                $plan->setRelation('brand', $brand);

                return ['id' => $plan->id, ...self::metadata($plan), 'type_label' => $plan->type_label, 'schedule' => $plan->formatted_schedule];
            })->values(),
            'folders' => $folderOptions,
        ];
    }
}
