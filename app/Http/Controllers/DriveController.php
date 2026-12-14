<?php

namespace App\Http\Controllers;

use App\Http\Requests\DriveFolderRequest;
use App\Http\Requests\DriveOrderRequest;
use App\Http\Requests\DrivePackageRequest;
use App\Http\Requests\DriveUploadRequest;
use App\Models\Brand;
use App\Models\DriveFile;
use App\Models\DriveFolder;
use App\Models\DrivePackage;
use App\Models\TeamWorkflow;
use App\Services\DriveFileUploadService;
use App\Services\DrivePlannerSelection;
use App\Services\DriveReadiness;
use App\Services\DriveStorageService;
use App\Services\MediaCleanupService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class DriveController extends Controller
{
    public function __construct(private readonly DriveStorageService $storage, private readonly MediaCleanupService $cleanup) {}

    private function draft(DrivePackage $package): void
    {
        if ($package->status !== 'draft') {
            throw ValidationException::withMessages(['drive' => 'Paket sudah siap publish. Jadikan Draft sebelum mengubah materi.']);
        }
    }

    private function problem(string $url, string $message, string $action = 'files')
    {
        return redirect()->to($url)->withInput(['form_kind' => 'drive', 'drive_action' => $action])->withErrors(['drive' => $message]);
    }

    public function storeFolder(DriveFolderRequest $request, Brand $brand)
    {
        $data = $request->validated();
        $ancestor = isset($data['parent_id']) ? DriveFolder::find($data['parent_id']) : null;
        for ($depth = 0; $ancestor; $ancestor = $ancestor->parent) {
            if (++$depth >= 8) {
                return $this->problem(route('brands.index', ['tab' => 'drive', 'drive_brand' => $brand->id]), 'Folder maksimal 8 tingkat. Gunakan nama campaign yang ringkas.', 'folder');
            }
        }
        $folder = $brand->driveFolders()->create([...$data, 'created_by' => $request->user()->id]);

        return redirect()->to($folder->browserUrl())->with('success', 'Folder baru berhasil dibuat.');
    }

    public function plannerOptions(Request $request, Brand $brand, DrivePlannerSelection $selection)
    {
        abort_if(TeamWorkflow::enabled() && ! $request->user()->isSuperAdmin(), 403);
        $request->validate(['month' => ['nullable', 'string', 'regex:/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/D']]);

        return response()->json($selection->options($brand, $request->query('month')), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function updateFolder(DriveFolderRequest $request, DriveFolder $driveFolder)
    {
        $driveFolder->update(['name' => $request->validated('name')]);

        return redirect()->to($driveFolder->browserUrl())->with('success', 'Nama folder diperbarui.');
    }

    public function destroyFolder(Request $request, DriveFolder $driveFolder)
    {
        $this->authorize('manage-drive');
        $url = $driveFolder->parent?->browserUrl() ?? route('brands.index', ['tab' => 'drive', 'drive_brand' => $driveFolder->brand_id]);
        $deleted = DB::transaction(function () use ($driveFolder): bool {
            $folder = DriveFolder::lockForUpdate()->findOrFail($driveFolder->id);
            if ($folder->children()->exists() || $folder->packages()->exists()) {
                return false;
            }

            return $folder->delete();
        });
        if (! $deleted) {
            return $this->problem($url, 'Folder harus kosong sebelum dihapus. Isi folder tetap aman.');
        }

        return redirect()->to($url)->with('success', 'Folder kosong berhasil dihapus.');
    }

    public function storePackage(DrivePackageRequest $request, Brand $brand)
    {
        abort_if(TeamWorkflow::enabled(), 403, 'Buat paket dari tugas produksi.');
        $package = DB::transaction(fn () => $brand->drivePackages()->create([...$request->packageData(), 'created_by' => $request->user()->id, 'status' => 'draft']));

        return redirect()->to($package->preparationUrl())->with('success', 'Konten dipilih. Selanjutnya unggah file final dan lengkapi caption.');
    }

    public function updatePackage(DrivePackageRequest $request, DrivePackage $drivePackage)
    {
        DB::transaction(function () use ($request, $drivePackage): void {
            $data = $request->packageData();
            $package = DrivePackage::lockForUpdate()->findOrFail($drivePackage->id);
            if (TeamWorkflow::enabled()) {
                $this->authorize('update', $package);
                abort_if($package->teamWorkflow && (int) $data['content_plan_id'] !== $package->content_plan_id, 403);
                abort_if(! $package->teamWorkflow && TeamWorkflow::where('content_plan_id', $data['content_plan_id'])->exists(), 403);
                abort_if(! $request->user()->isSuperAdmin() && (int) ($data['folder_id'] ?? null) !== (int) $package->folder_id, 403);
            }
            $this->draft($package);
            $package->update($data);
        });

        return redirect()->to($drivePackage->preparationUrl())->with('success', 'Paket dan caption berhasil disimpan.');
    }

    public function state(Request $request, DrivePackage $drivePackage)
    {
        $this->authorize('update', $drivePackage);
        abort_if(TeamWorkflow::enabled() && $drivePackage->teamWorkflow, 403, 'Gunakan serah terima dari tugas.');
        if (! in_array($request->input('state'), ['draft', 'ready'], true)) {
            return $this->problem($drivePackage->preparationUrl(), 'Status paket tidak valid.');
        }
        $message = DB::transaction(function () use ($request, $drivePackage) {
            $package = DrivePackage::lockForUpdate()->with('files')->findOrFail($drivePackage->id);
            $this->authorize('update', $package);
            abort_if(TeamWorkflow::enabled() && $package->teamWorkflow, 403, 'Gunakan serah terima dari tugas.');
            if ($request->input('state') === 'ready') {
                foreach (app(DriveReadiness::class)->checks($package) as $check) {
                    if (! $check['met']) {
                        return $check['message'];
                    }
                }
            }
            $ready = $request->input('state') === 'ready';
            $package->update(['status' => $ready ? 'ready' : 'draft', 'ready_by' => $ready ? $request->user()->id : null, 'ready_at' => $ready ? now() : null]);

            return null;
        });
        if ($message) {
            return $this->problem($drivePackage->preparationUrl(), $message);
        }

        return redirect()->to($request->input('state') === 'ready' ? $drivePackage->browserUrl() : $drivePackage->preparationUrl())->with('success', $request->input('state') === 'ready' ? 'Paket siap publish. Uploader dapat mengunduhnya.' : 'Paket kembali ke Draft dan dapat diedit Cam-Edit.');
    }

    public function upload(DriveUploadRequest $request, DrivePackage $drivePackage)
    {
        try {
            app(DriveFileUploadService::class)->store($drivePackage, $request->user(), $request->file('files'), $request->validated('kind'),
                $request->validated('upload_token') ? strtolower($request->validated('upload_token')) : null);
        } catch (Throwable $exception) {
            if ($exception instanceof AuthorizationException || $exception instanceof HttpExceptionInterface) {
                throw $exception;
            }
            if ($exception instanceof ValidationException) {
                if ($request->expectsJson()) {
                    throw $exception;
                }

                return $this->problem($drivePackage->preparationUrl(), collect($exception->errors())->flatten()->first());
            }
            report($exception);
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Upload gagal. File sebelumnya tetap tersimpan; coba kembali.'], 503);
            }

            return $this->problem($drivePackage->preparationUrl(), 'Upload gagal. File sebelumnya tetap tersimpan; coba kembali.');
        }

        return $request->expectsJson() ? response()->json(['message' => 'File tersimpan.'], 201) : redirect()->to($drivePackage->preparationUrl())->with('success', 'File berhasil diunggah.');
    }

    public function order(DriveOrderRequest $request, DrivePackage $drivePackage)
    {
        DB::transaction(function () use ($request, $drivePackage): void {
            $package = DrivePackage::lockForUpdate()->findOrFail($drivePackage->id);
            $this->authorize('update', $package);
            $this->draft($package);
            $snapshot = fn () => $package->files()->get(['id', 'position', 'kind', 'label', 'notes'])->keyBy('id')->sortKeys()->toArray();
            $before = $snapshot();
            foreach ($request->validated('items') as $item) {
                $package->files()->whereKey($item['id'])->update(collect($item)->only('position', 'kind', 'label', 'notes')->all());
            }
            foreach (['asset', 'attachment'] as $kind) {
                foreach ($package->files()->where('kind', $kind)->get()->values() as $position => $file) {
                    $file->update(['position' => $position + 1]);
                }
            }
            if ($before !== $snapshot()) {
                $package->increment('material_revision');
            }
        });

        return redirect()->to($drivePackage->preparationUrl())->with('success', 'Urutan dan keterangan file berhasil disimpan.');
    }

    public function destroyFile(Request $request, DriveFile $driveFile)
    {
        $package = $driveFile->package;
        $this->authorize('update', $package);
        if ($package->status !== 'draft') {
            return $this->problem($package->preparationUrl(), 'Jadikan paket Draft sebelum menghapus file.');
        }
        DB::transaction(function () use ($driveFile): void {
            $package = DrivePackage::lockForUpdate()->findOrFail($driveFile->drive_package_id);
            $this->authorize('update', $package);
            $this->draft($package);
            $this->cleanup->queue([$driveFile->path], 'drive');
            if (! $package->files()->whereKey($driveFile->id)->delete()) {
                return;
            }
            foreach (['asset', 'attachment'] as $kind) {
                foreach ($package->files()->where('kind', $kind)->get()->values() as $index => $file) {
                    $file->update(['position' => $index + 1]);
                }
            }
            $package->increment('material_revision');
        });

        return redirect()->to($package->preparationUrl())->with('success', 'File dihapus dari paket.');
    }

    public function destroyPackage(Request $request, DrivePackage $drivePackage)
    {
        $this->authorize('update', $drivePackage);
        abort_if(TeamWorkflow::enabled() && $drivePackage->teamWorkflow, 403, 'Paket aktif terhubung dengan tugas.');
        if ($drivePackage->status !== 'draft' && ! $request->user()->isSuperAdmin()) {
            return $this->problem($drivePackage->preparationUrl(), 'Jadikan paket Draft sebelum menghapusnya.');
        }
        $url = $drivePackage->folder?->browserUrl() ?? route('brands.index', ['tab' => 'drive', 'drive_brand' => $drivePackage->brand_id]);
        DB::transaction(function () use ($request, $drivePackage): void {
            $package = DrivePackage::lockForUpdate()->findOrFail($drivePackage->id);
            $this->authorize('update', $package);
            abort_if(TeamWorkflow::enabled() && $package->teamWorkflow, 403, 'Paket aktif terhubung dengan tugas.');
            if ($package->status !== 'draft' && ! $request->user()->isSuperAdmin()) {
                $this->draft($package);
            }
            $this->cleanup->queue($package->files()->pluck('path')->all(), 'drive');
            $package->delete();
        });

        return redirect()->to($url)->with('success', 'Paket berhasil dihapus.');
    }

    private function disposition(string $type, string $name): string
    {
        $name = $this->storage->safeName($name);
        $fallback = preg_replace('/[^\x20-\x7e]|%/', '-', Str::ascii($name)) ?: 'file';

        return HeaderUtils::makeDisposition($type, $name, $fallback);
    }

    public function preview(DriveFile $driveFile)
    {
        $this->authorize('view', $driveFile->package);
        abort_unless($driveFile->previewType(), 415);
        abort_unless(Storage::disk('drive')->exists($driveFile->path), 404);

        return response()->file(Storage::disk('drive')->path($driveFile->path), [
            'Content-Type' => $driveFile->previewType() === 'text' ? 'text/plain; charset=UTF-8' : $driveFile->mime_type,
            'Content-Disposition' => $this->disposition('inline', $driveFile->original_name), 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function download(DriveFile $driveFile)
    {
        $this->authorize('download', $driveFile->package);
        abort_unless(Storage::disk('drive')->exists($driveFile->path), 404);

        return response()->download(Storage::disk('drive')->path($driveFile->path), $this->storage->safeName($driveFile->original_name), [
            'Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function bundle(DrivePackage $drivePackage)
    {
        $this->authorize('download', $drivePackage);
        $drivePackage->load('files', 'brand');
        if ($drivePackage->files->isEmpty()) {
            return $this->problem($drivePackage->browserUrl(), 'Paket belum memiliki file untuk diunduh.');
        }
        try {
            $path = $this->storage->bundle($drivePackage);
        } catch (Throwable $exception) {
            report($exception);

            return $this->problem($drivePackage->browserUrl(), 'ZIP belum dapat disiapkan. Periksa ketersediaan file atau unduh file satu per satu.');
        }

        return response()->download($path, (Str::slug($drivePackage->title) ?: 'paket').'.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend(true);
    }
}
