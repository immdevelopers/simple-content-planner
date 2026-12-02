<?php

namespace App\Services;

use App\Http\Requests\DriveUploadRequest;
use App\Models\DriveFile;
use App\Models\DrivePackage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class DriveChunkUploadService
{
    public const CHUNK_BYTES = 4194304;

    public function __construct(private readonly DriveFileUploadService $uploads, private readonly DriveStorageService $storage) {}

    public function pruneExpired(): int
    {
        $disk = Storage::disk('drive');
        $removed = 0;
        foreach ($disk->directories('chunk-uploads') as $root) {
            $lock = fopen($disk->path($root.'/.lock'), 'c');
            if (! $lock) {
                continue;
            }
            try {
                if (! flock($lock, LOCK_EX | LOCK_NB)) {
                    continue;
                }
                foreach ($disk->directories($root) as $directory) {
                    $manifest = $directory.'/manifest.json';
                    if ($disk->lastModified($disk->exists($manifest) ? $manifest : $directory) < time() - 86400) {
                        $disk->deleteDirectory($directory);
                        $removed++;
                    }
                }
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }

        return $removed;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['chunk' => $message]);
    }

    public function accept(DrivePackage $package, User $user, string $token, array $data, UploadedFile $chunk): array
    {
        $token = strtolower($token);
        $size = (int) $data['size'];
        $count = (int) $data['count'];
        $index = (int) $data['index'];
        if ($count !== (int) ceil($size / self::CHUNK_BYTES) || $index >= $count || $chunk->getSize() !== min(self::CHUNK_BYTES, $size - $index * self::CHUNK_BYTES)) {
            $this->invalid('Ukuran atau urutan bagian upload tidak sesuai. Pilih ulang file lalu coba kembali.');
        }
        if ($data['kind'] === 'thumbnail' && $size > 10485760) {
            $this->invalid('Thumbnail maksimal 10 MB.');
        }
        $disk = Storage::disk('drive');
        $root = 'chunk-uploads/'.$user->id;
        $directory = $root.'/'.$token;
        $disk->makeDirectory($root);
        $lock = fopen($disk->path($root.'/.lock'), 'c');
        if (! $lock || ! flock($lock, LOCK_EX)) {
            throw new RuntimeException('Upload sedang diproses. Coba kembali.');
        }
        try {
            $metadata = ['package_id' => $package->id, 'user_id' => $user->id, 'name' => $data['name'], 'size' => $size, 'count' => $count, 'kind' => $data['kind']];
            if ($saved = DriveFile::where('upload_token', $token)->first()) {
                abort_unless((int) $saved->drive_package_id === $package->id && (int) $saved->uploaded_by === $user->id, 403);
                if ($saved->size !== $size || $saved->original_name !== $this->storage->safeName($data['name']) || $saved->kind !== $data['kind']) {
                    $this->invalid('Kode upload sudah digunakan untuk file yang berbeda. Pilih ulang file.');
                }

                return ['complete' => true, 'next_index' => $count];
            }
            if ($package->fresh()->status !== 'draft') {
                $disk->deleteDirectory($directory);
                $this->invalid('Paket sudah siap publish. Jadikan Draft sebelum mengubah materi.');
            }
            // The user lock protects both pruning and concurrent requests across app workers.
            foreach ($disk->directories($root) as $old) {
                $manifest = $old.'/manifest.json';
                if ($disk->lastModified($disk->exists($manifest) ? $manifest : $old) < time() - 86400 || DriveFile::where('upload_token', basename($old))->exists()) {
                    $disk->deleteDirectory($old);
                }
            }
            $manifest = $directory.'/manifest.json';
            if ($disk->exists($manifest)) {
                $session = json_decode($disk->get($manifest), true, 512, JSON_THROW_ON_ERROR);
                if ($session['metadata'] !== $metadata) {
                    $this->invalid('Pilihan file berubah. Pilih ulang file lalu mulai upload baru.');
                }
            } else {
                if ($index !== 0) {
                    $this->invalid('Upload sementara kedaluwarsa. Pilih ulang file lalu coba kembali.');
                }
                if (count($disk->directories($root)) >= 3) {
                    $this->invalid('Maksimal 3 upload besar belum selesai. Lanjutkan file yang tertunda atau coba setelah 24 jam.');
                }
                if (disk_free_space($disk->path($root)) < $size * 2 + 104857600) {
                    $this->invalid('Ruang penyimpanan belum cukup untuk upload ini. Hubungi Super Admin.');
                }
                $session = ['metadata' => $metadata, 'next_index' => 0];
            }
            if ($index > $session['next_index']) {
                $this->invalid('Ada bagian upload yang belum diterima. Coba upload kembali.');
            }
            $part = $directory.'/'.$index.'.part';
            if ($index < $session['next_index']) {
                if (! $disk->exists($part) || ! hash_equals(hash_file('sha256', $disk->path($part)), hash_file('sha256', $chunk->getRealPath()))) {
                    $this->invalid('Isi bagian upload berubah. Pilih ulang file lalu coba kembali.');
                }
            } else {
                $stream = fopen($chunk->getRealPath(), 'rb');
                try {
                    $disk->put($part, $stream);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
                $session['next_index']++;
            }
            $disk->put($manifest, json_encode($session, JSON_THROW_ON_ERROR));
            if ($session['next_index'] < $count) {
                return ['complete' => false, 'next_index' => $session['next_index']];
            }
            $assembled = $disk->path($directory.'/assembled');
            $output = fopen($assembled, 'wb');
            if (! $output) {
                throw new RuntimeException('File belum dapat dirakit.');
            }
            try {
                for ($i = 0; $i < $count; $i++) {
                    $input = fopen($disk->path($directory.'/'.$i.'.part'), 'rb');
                    if (! $input) {
                        throw new RuntimeException('Ada bagian upload yang tidak tersedia.');
                    }
                    try {
                        if (stream_copy_to_stream($input, $output) === false) {
                            throw new RuntimeException('File belum dapat dirakit.');
                        }
                    } finally {
                        fclose($input);
                    }
                }
            } finally {
                fclose($output);
            }
            clearstatcache(true, $assembled);
            if (filesize($assembled) !== $size) {
                $this->invalid('Ukuran file hasil upload tidak sesuai. Coba kembali.');
            }
            $file = new UploadedFile($assembled, $data['name'], null, null, true);
            try {
                Validator::make(['files' => [$file]], ['files.*' => DriveUploadRequest::fileRules($data['kind'])])->validate();
                $this->uploads->store($package, $user, [$file], $data['kind'], $token);
            } catch (ValidationException $exception) {
                $disk->deleteDirectory($directory);
                throw $exception;
            }
            try {
                $disk->deleteDirectory($directory);
            } catch (Throwable $exception) {
                report($exception); // The persisted receipt still makes retries idempotent.
            }

            return ['complete' => true, 'next_index' => $count];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
