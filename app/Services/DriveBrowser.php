<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\DrivePackage;
use Illuminate\Http\Request;

class DriveBrowser
{
    public function data(Request $request): array
    {
        $preparing = $request->query('tab') === 'upload';
        $brand = in_array($request->query('tab'), ['drive', 'upload'], true) && $request->filled('drive_brand') ? Brand::findOrFail($request->integer('drive_brand')) : null;
        $package = null;
        $folder = null;
        $query = is_string($request->query('drive_q')) ? mb_substr(trim($request->query('drive_q')), 0, 120) : '';
        $status = in_array($request->query('drive_status'), ['draft', 'ready'], true) ? $request->query('drive_status') : '';
        $view = ! $brand && in_array($request->query('drive_view'), ['all', 'ready', 'draft'], true) ? $request->query('drive_view') : 'brands';
        if ($brand && $request->filled('drive_package')) {
            $package = $brand->drivePackages()->with('files.uploader', 'creator', 'readyBy', 'contentPlan')->findOrFail($request->integer('drive_package'));
            $folder = $package->folder;
        } elseif ($brand && $request->filled('drive_folder')) {
            $folder = $brand->driveFolders()->findOrFail($request->integer('drive_folder'));
        }
        $breadcrumbs = collect();
        for ($ancestor = $folder; $ancestor && $breadcrumbs->count() < 20; $ancestor = $ancestor->parent) {
            $breadcrumbs->prepend($ancestor);
        }
        $folders = $brand ? $brand->driveFolders()->where('parent_id', $folder?->id)->withCount(['packages' => fn ($q) => $q->whereHas('files'), 'children'])->orderBy('name')->get() : collect();
        $packages = ! $preparing && ! $package && ($brand || $view !== 'brands') ? ($brand ? $brand->drivePackages() : DrivePackage::query())
            ->whereHas('files')
            ->when($brand && $query === '', fn ($q) => $q->where('folder_id', $folder?->id))
            ->when($query !== '', fn ($q) => $q->where(fn ($q) => $q->where('title', 'like', '%'.$query.'%')->orWhere('caption', 'like', '%'.$query.'%')->orWhereHas('files', fn ($f) => $f->where('original_name', 'like', '%'.$query.'%')->orWhere('label', 'like', '%'.$query.'%'))->when(! $brand, fn ($q) => $q->orWhereHas('brand', fn ($b) => $b->where('name', 'like', '%'.$query.'%')))))
            ->when($brand ? $status : ($view === 'all' ? '' : $view), fn ($q, $value) => $q->where('status', $value))
            ->with('files', 'folder', 'creator', 'brand')->withCount('files')->withSum('files', 'size')
            ->orderByDesc('updated_at')->paginate(12, ['*'], 'drive_page')->withQueryString() : null;

        $uploadStatus = in_array($request->query('drive_status'), ['draft', 'ready', 'all'], true) ? $request->query('drive_status') : 'draft';
        $uploads = $preparing && ! $package ? DrivePackage::query()
            ->when($brand, fn ($q) => $q->where('brand_id', $brand->id))
            ->when($uploadStatus !== 'all', fn ($q) => $q->where('status', $uploadStatus))
            ->when($query !== '', fn ($q) => $q->where(fn ($q) => $q->where('title', 'like', '%'.$query.'%')->orWhereHas('brand', fn ($b) => $b->where('name', 'like', '%'.$query.'%'))))
            ->with('files', 'folder', 'creator', 'brand')->withCount('files')->orderByDesc('updated_at')->orderByDesc('id')->paginate(12, ['*'], 'drive_page')->withQueryString() : null;

        $allFolders = $brand ? $brand->driveFolders()->orderBy('name')->get()->keyBy('id') : collect();
        foreach ($allFolders as $item) {
            $parts = [$item->name];
            for ($parent = $allFolders->get($item->parent_id); $parent && count($parts) < 8; $parent = $allFolders->get($parent->parent_id)) {
                array_unshift($parts, $parent->name);
            }
            $item->setAttribute('display_path', implode(' / ', $parts));
        }

        $formBrand = $brand;
        if (! $formBrand && old('form_kind') === 'drive' && old('drive_action') === 'package' && filter_var(old('brand_id'), FILTER_VALIDATE_INT)) {
            $formBrand = Brand::find(old('brand_id'));
        }

        return ['drivePreparing' => $preparing, 'uploadPackages' => $uploads, 'uploadStatus' => $uploadStatus, 'driveBrand' => $brand, 'driveFormBrand' => $formBrand, 'driveView' => $view, 'driveFolder' => $folder, 'drivePackage' => $package, 'driveBreadcrumbs' => $breadcrumbs,
            'driveFolders' => $folders, 'drivePackages' => $packages, 'driveQuery' => $query, 'driveStatus' => $status,
            'driveAllFolders' => $allFolders->sortBy('display_path')->values(),
            'drivePlannerOptions' => $formBrand ? app(DrivePlannerSelection::class)->options($formBrand, is_string(old('planner_month')) ? old('planner_month') : ($package?->posting_date?->format('Y-m'))) : ['brand' => ['name' => 'Brand'], 'month' => '', 'months' => collect(), 'plans' => collect(), 'folders' => collect()]];
    }
}
