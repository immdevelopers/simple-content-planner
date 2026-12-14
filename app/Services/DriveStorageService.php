<?php

namespace App\Services;

use App\Models\DrivePackage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class DriveStorageService
{
    public function ensureDirectory(string $key): string
    {
        $directory = Storage::disk('drive')->path($key);
        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Direktori penyimpanan belum tersedia.');
        }

        return $directory;
    }

    public function withVolumeLock(callable $operation): mixed
    {
        $handle = fopen($this->ensureDirectory('.locks').DIRECTORY_SEPARATOR.'volume', 'c');
        if (! $handle) {
            throw new RuntimeException('Penyimpanan sementara belum tersedia.');
        }
        try {
            if (! flock($handle, LOCK_EX)) {
                throw new RuntimeException('Penyimpanan sedang sibuk. Coba kembali.');
            }

            return $operation();
        } finally {
            fclose($handle);
        }
    }

    public function requireSpace(int $bytes, ?string $directory = null): void
    {
        $root = $directory ?? Storage::disk('drive')->path('.locks');
        $free = disk_free_space($root);
        if ($free === false || $free < $bytes + 104857600) {
            throw new RuntimeException('Ruang penyimpanan belum cukup. Coba kembali setelah ruang tersedia.');
        }
    }

    public function store(DrivePackage $package, UploadedFile $file, ?callable $trackPath = null, ?string $staged = null): array
    {
        // Original publish assets are preserved byte-for-byte on a private disk.
        $path = 'uploads/'.$package->brand_id.'/'.$package->id.'/'.Str::uuid();
        $metadata = ['path' => $path, 'original_name' => $this->safeName($file->getClientOriginalName()), 'mime_type' => $file->getMimeType() ?: 'application/octet-stream', 'size' => $file->getSize()];
        if ($trackPath) {
            $trackPath($path);
        }
        if ($staged) {
            $disk = Storage::disk('drive');
            $disk->makeDirectory(dirname($path));
            $source = $disk->path($staged);
            $destination = $disk->path($path);
            if (stat(dirname($source))['dev'] !== stat(dirname($destination))['dev'] || ! rename($source, $destination)) {
                throw new RuntimeException('File belum dapat dipindah secara atomik. Coba kembali.');
            }

            return $metadata;
        }
        $stream = fopen($file->getRealPath(), 'rb');
        try {
            if (! is_resource($stream) || ! Storage::disk('drive')->put($path, $stream)) {
                throw new RuntimeException('File tidak dapat disimpan.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return $metadata;
    }

    public function safeName(string $name): string
    {
        return mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]/u', '', str_replace(['/', '\\'], '-', $name)) ?? ''), 0, 240) ?: 'file';
    }

    public function bundle(DrivePackage $package): string
    {
        return $this->withVolumeLock(fn () => $this->buildBundle($package));
    }

    private function buildBundle(DrivePackage $package): string
    {
        $disk = Storage::disk('drive');
        foreach ($disk->files('exports') as $old) {
            if ($disk->lastModified($old) < time() - 86400) {
                $disk->delete($old);
            }
        }
        $key = 'exports/'.Str::uuid().'.zip';
        $disk->makeDirectory('exports');
        $path = $disk->path($key);
        $this->requireSpace($package->files->sum('size') + 1048576, dirname($path));
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('ZIP belum dapat dibuat.');
        }
        try {
            $manifest = "{$package->title}\nBrand: {$package->brand->name}\nFormat: ".DrivePackage::TYPES[$package->type]."\nTujuan: ".implode(', ', $package->platforms)."\n\n".($package->posting_date?->format('d-m-Y') ?? 'Belum dijadwalkan')."\n\nURUTAN FILE\n";
            foreach ($package->files as $file) {
                if (! $disk->exists($file->path)) {
                    throw new RuntimeException('Ada file yang tidak tersedia. Hubungi Cam-Edit untuk memeriksa paket.');
                }
                $group = match ($file->kind) {
                    'thumbnail' => 'thumbnail', 'attachment' => 'pendukung', default => 'konten'
                };
                $filename = sprintf('%02d_', $file->position).(Str::slug(pathinfo($file->original_name, PATHINFO_FILENAME)) ?: 'file').'_'.$file->id;
                $extension = preg_replace('/[^a-z0-9]/i', '', pathinfo($file->original_name, PATHINFO_EXTENSION));
                $entry = $group.'/'.$filename.($extension ? '.'.$extension : '');
                if (! $zip->addFile($disk->path($file->path), $entry)) {
                    throw new RuntimeException('File gagal dimasukkan ke ZIP.');
                }
                $zip->setCompressionName($entry, ZipArchive::CM_STORE);
                $manifest .= "{$entry}\n".($file->label ?: $file->original_name)."\n".($file->notes ?? '')."\n\n";
            }
            $zip->addFromString('caption.txt', $package->caption ?? '');
            $zip->addFromString('urutan-file.txt', $manifest);
            if (! $zip->close()) {
                throw new RuntimeException('ZIP gagal diselesaikan.');
            }
        } catch (\Throwable $exception) {
            try {
                $zip->close();
            } catch (\Throwable) {
            }
            $disk->delete($key);
            throw $exception;
        }

        return $path;
    }
}
