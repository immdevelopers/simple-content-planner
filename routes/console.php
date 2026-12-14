<?php

use App\Models\TeamWorkflow;
use App\Services\DriveChunkUploadService;
use App\Services\MediaCleanupService;
use App\Services\TeamWork;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
Artisan::command('media:cleanup', function (MediaCleanupService $cleanup, DriveChunkUploadService $uploads): int {
    $uploads->pruneExpired();
    $remaining = $cleanup->flush();
    $failed = $cleanup->failedCount();
    $this->info("Pembersihan media selesai. Tersisa {$remaining} file, {$failed} perlu ditinjau.");

    return $remaining ? 1 : 0;
})->purpose('Retry pending media cleanup after a storage failure');

Artisan::command('team:remind', function (TeamWork $work): void {
    if (TeamWorkflow::enabled()) {
        $work->remind();
    }
})->purpose('Create reminders for active team assignments');

$reminders = Schedule::command('team:remind')->everyMinute()->withoutOverlapping();
$cleanup = Schedule::command('media:cleanup')->hourly()->withoutOverlapping();

if (app()->isProduction()) {
    Schedule::useCache('database');
    $reminders->onOneServer();
    $cleanup->onOneServer();
}
