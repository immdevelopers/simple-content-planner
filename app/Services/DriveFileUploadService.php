<?php

namespace App\Services;

use App\Models\DriveFile;
use App\Models\DrivePackage;
use App\Models\TeamWorkflow;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class DriveFileUploadService
{
    public function __construct(private readonly DriveStorageService $storage, private readonly MediaCleanupService $cleanup) {}

    public function store(DrivePackage $package, User $user, array $files, string $kind, ?string $token = null, ?string $staged = null): void
    {
        $files = array_values($files);
        $digest = $token && ! $staged ? hash_file('sha256', $files[0]->getRealPath()) : null;
        if ($digest === false) {
            throw new \RuntimeException('Identitas file belum dapat diperiksa.');
        }
        $newPaths = [];
        try {
            $save = function () use ($package, $user, $files, $kind, $token, $digest, $staged, &$newPaths): void {
                DB::transaction(function () use ($package, $user, $files, $kind, $token, $digest, $staged, &$newPaths): void {
                    $package = DrivePackage::lockForUpdate()->with('files')->findOrFail($package->id);
                    if (TeamWorkflow::enabled()) {
                        Gate::forUser(User::findOrFail($user->id))->authorize('update', $package);
                    }
                    if ($token && ($saved = DriveFile::where('upload_token', $token)->first())) {
                        abort_unless($saved->drive_package_id === $package->id && $saved->uploaded_by === $user->id, 403);
                        if ($saved->kind !== $kind || $saved->upload_digest !== $digest
                            || $saved->size !== $files[0]->getSize() || $saved->original_name !== $this->storage->safeName($files[0]->getClientOriginalName())) {
                            throw ValidationException::withMessages(['files' => 'Kode upload sudah digunakan untuk file yang berbeda.']);
                        }

                        return;
                    }
                    if ($package->status !== 'draft') {
                        throw ValidationException::withMessages(['drive' => 'Paket sudah siap publish. Jadikan Draft sebelum mengubah materi.']);
                    }
                    $replacing = $kind === 'thumbnail' ? $package->files->where('kind', 'thumbnail') : collect();
                    if ($package->files->count() - $replacing->count() + count($files) > config('drive.max_files')) {
                        throw ValidationException::withMessages(['files' => 'Maksimal 50 file per paket.']);
                    }
                    if ($package->files->sum('size') - $replacing->sum('size') + collect($files)->sum(fn ($f) => $f->getSize()) > config('drive.package_max_bytes')) {
                        throw ValidationException::withMessages(['files' => 'Ukuran seluruh paket maksimal 2 GB.']);
                    }
                    $position = (int) $package->files->where('kind', $kind)->max('position');
                    if (! $staged) {
                        $this->storage->requireSpace(collect($files)->sum(fn ($file) => $file->getSize()));
                    }
                    foreach ($files as $file) {
                        $stored = $this->storage->store($package, $file, function (string $path) use (&$newPaths): void {
                            $newPaths[] = $path;
                        }, $staged);
                        $package->files()->create([...$stored, 'uploaded_by' => $user->id, 'upload_token' => $token, 'upload_digest' => $digest, 'kind' => $kind, 'position' => $kind === 'thumbnail' ? 1 : ++$position, 'label' => mb_substr(pathinfo($stored['original_name'], PATHINFO_FILENAME), 0, 120)]);
                    }
                    $this->cleanup->queue($replacing->pluck('path')->all(), 'drive');
                    foreach ($replacing as $file) {
                        $file->delete();
                    }
                    $package->increment('material_revision');
                });
            };
            if ($staged) {
                $save();
            } else {
                $this->storage->withVolumeLock($save);
            }
        } catch (Throwable $exception) {
            foreach ($newPaths as $path) {
                rescue(fn () => $this->cleanup->discardNew($path, 'drive'), report: true);
            }
            throw $exception;
        }
    }
}
