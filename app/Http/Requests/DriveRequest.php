<?php

namespace App\Http\Requests;

class DriveRequest extends PlannerFormRequest
{
    public function authorize(): bool
    {
        if (\App\Models\TeamWorkflow::enabled()) {
            $package = $this->route('drivePackage');

            return $package ? $this->user()->can('update', $package) : $this->user()->isSuperAdmin();
        }

        return $this->user()?->canManageDrive() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $entity = $this->route('drivePackage') ?? $this->route('driveFolder');
        $this->merge(['form_kind' => 'drive', 'drive_action' => str_contains($this->route()->getName(), 'folders.') ? 'folder' : 'package', 'drive_entity_id' => $entity?->id]);
    }

    protected function getRedirectUrl(): string
    {
        if ($package = $this->route('drivePackage')) {
            return $package->preparationUrl();
        }
        if ($folder = $this->route('driveFolder')) {
            return $folder->parent?->browserUrl() ?? route('brands.index', ['tab' => 'drive', 'drive_brand' => $folder->brand_id]);
        }

        $brand = $this->route('brand');
        if (! str_contains($this->route()->getName(), 'folders.')) {
            $folderId = filter_var($this->input('folder_id'), FILTER_VALIDATE_INT);
            $folder = $folderId && $brand ? $brand->driveFolders()->find($folderId) : null;

            return route('brands.index', array_filter(['tab' => 'upload', 'drive_brand' => $brand?->id, 'drive_folder' => $folder?->id]));
        }
        $folderId = $this->input(str_contains($this->route()->getName(), 'folders.') ? 'parent_id' : 'folder_id');
        if ($brand && is_scalar($folderId) && ($folder = $brand->driveFolders()->find($folderId))) {
            return $folder->browserUrl();
        }

        return route('brands.index', ['tab' => 'drive', 'drive_brand' => $brand?->id]);
    }
}
