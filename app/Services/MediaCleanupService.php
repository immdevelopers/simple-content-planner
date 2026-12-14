<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\ContentImage;
use App\Models\DriveFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MediaCleanupService
{
    private const MAX_ATTEMPTS = 8;

    public function __construct(private readonly MediaStorageService $media) {}

    // Called inside the same database transaction as the record deletion.
    public function queue(array $keys, ?string $disk = null): void
    {
        foreach (array_unique(array_filter($keys)) as $key) {
            DB::table('media_deletions')->insertOrIgnore([
                'object_key' => $key, 'storage_disk' => $disk, 'attempts' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function discardNew(string $key, string $disk): void
    {
        try {
            $this->remove($key, $disk);
        } catch (Throwable $exception) {
            $this->queue([$key], $disk);
            report($exception);
        }
    }

    public function flush(int $batch = 500): int
    {
        $cutoff = now();
        $due = fn ($query) => $query->whereNull('retry_at')->orWhere('retry_at', '<=', $cutoff);
        $queue = DB::table('media_deletions')->where('attempts', '<', self::MAX_ATTEMPTS)->where($due);
        $lastId = (clone $queue)->max('id');
        if ($lastId) {
            $queue->where('id', '<=', $lastId)->chunkById($batch, function ($batch) use ($due): void {
                foreach ($batch as $deletion) {
                    $item = DB::table('media_deletions')->where('id', $deletion->id);
                    if (! (clone $item)->where('attempts', $deletion->attempts)->where($due)->update(['retry_at' => now()->addHour()])) {
                        continue;
                    }
                    try {
                        if ($deletion->storage_disk === 'drive') {
                            app(DriveStorageService::class)->withVolumeLock(fn () => $this->remove($deletion->object_key, 'drive'));
                        } else {
                            $this->remove($deletion->object_key, $deletion->storage_disk);
                        }
                        $item->delete();
                    } catch (Throwable $exception) {
                        $attempts = $deletion->attempts + 1;
                        $item->update([
                            'attempts' => $attempts, 'retry_at' => now()->addMinutes(5 * (2 ** ($attempts - 1))), 'updated_at' => now(),
                        ]);
                        report($exception);
                    }
                }
            });
        }

        return DB::table('media_deletions')->count();
    }

    public function failedCount(): int
    {
        return DB::table('media_deletions')->where('attempts', '>=', self::MAX_ATTEMPTS)->count();
    }

    private function remove(string $key, ?string $storageDisk): void
    {
        if ($storageDisk === 'drive' && DriveFile::where('path', $key)->exists()) {
            return;
        }
        if ($storageDisk !== 'drive' && (ContentImage::where('file_path', $key)->exists() || Brand::where('logo_path', $key)->exists())) {
            return;
        }
        if ($storageDisk) {
            $disk = Storage::disk($storageDisk);
            if ($disk->exists($key) && ! $disk->delete($key)) {
                throw new \RuntimeException('Pembersihan file media gagal.');
            }
        } else {
            $this->media->deleteObject($key);
        }
    }
}
