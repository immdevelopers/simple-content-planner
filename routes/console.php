<?php

use App\Services\DriveChunkUploadService;
use App\Services\MediaCleanupService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
Artisan::command('media:cleanup', function (MediaCleanupService $cleanup, DriveChunkUploadService $uploads): int {
    $uploads->pruneExpired();
    $remaining = $cleanup->flush();
    $this->info("Pembersihan media selesai. Tersisa {$remaining} file tertunda.");

    return $remaining ? 1 : 0;
})->purpose('Retry pending media cleanup after a storage failure');
