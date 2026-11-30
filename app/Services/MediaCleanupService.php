<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MediaCleanupService
{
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

    public function flush(int $limit = 500): int
    {
        foreach (DB::table('media_deletions')->orderBy('id')->limit($limit)->get() as $deletion) {
            try {
                if ($deletion->storage_disk) {
                    $disk = Storage::disk($deletion->storage_disk);
                    if ($disk->exists($deletion->object_key) && ! $disk->delete($deletion->object_key)) {
                        throw new \RuntimeException('Pembersihan file Drive gagal.');
                    }
                } else {
                    $this->media->deleteObject($deletion->object_key);
                }
                DB::table('media_deletions')->where('id', $deletion->id)->delete();
            } catch (Throwable $exception) {
                report($exception);
                DB::table('media_deletions')->where('id', $deletion->id)->update([
                    'attempts' => $deletion->attempts + 1, 'updated_at' => now(),
                ]);
            }
        }

        return DB::table('media_deletions')->count();
    }
}
