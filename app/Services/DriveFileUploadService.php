<?php

namespace App\Services;

use App\Models\DriveFile;
use App\Models\DrivePackage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class DriveFileUploadService
{
    public function __construct(private readonly DriveStorageService $storage, private readonly MediaCleanupService $cleanup) {}

    public function store(DrivePackage $package, User $user, array $files, string $kind, ?string $token = null): void
    {
        $newPaths = [];
        try {
            DB::transaction(function () use ($package, $user, $files, $kind, $token, &$newPaths): void {
                $package = DrivePackage::lockForUpdate()->with('files')->findOrFail($package->id);
                if (\App\Models\TeamWorkflow::enabled()) {
                    \Illuminate\Support\Facades\Gate::forUser(User::findOrFail($user->id))->authorize('update', $package);
                }
                if ($token && ($saved = DriveFile::where('upload_token', $token)->first())) {
                    abort_unless($saved->drive_package_id === $package->id && $saved->uploaded_by === $user->id, 403);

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
                foreach ($files as $file) {
                    $stored = $this->storage->store($package, $file, function (string $path) use (&$newPaths): void {
                        $newPaths[] = $path;
                    });
                    $package->files()->create([...$stored, 'uploaded_by' => $user->id, 'upload_token' => $token, 'kind' => $kind, 'position' => $kind === 'thumbnail' ? 1 : ++$position, 'label' => mb_substr(pathinfo($stored['original_name'], PATHINFO_FILENAME), 0, 120)]);
                }
                $this->cleanup->queue($replacing->pluck('path')->all(), 'drive');
                foreach ($replacing as $file) {
                    $file->delete();
                }
                $package->touch();
            });
        } catch (Throwable $exception) {
            $this->cleanup->queue($newPaths, 'drive');
            $this->cleanup->flush();
            throw $exception;
        }
        $this->cleanup->flush();
    }
}
