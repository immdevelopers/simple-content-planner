<?php

use App\Models\Brand;
use App\Models\ContentImage;
use App\Models\ContentPlan;
use App\Models\DriveFile;
use App\Models\User;
use App\Services\MediaStorageService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// Read-only local environment check. Never print credentials or user content.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('local') || config('database.default') !== 'sqlite') {
    fwrite(STDERR, "Pemeriksaan ini khusus environment lokal SQLite.\n");
    exit(1);
}

$checks = [];
$checks['database_integrity'] = DB::select('PRAGMA quick_check')[0]->quick_check === 'ok';
$checks['foreign_keys'] = DB::select('PRAGMA foreign_key_check') === [];
$checks['application_key'] = filled(config('app.key'));
$checks['storage_writable'] = is_writable(storage_path('app')) && is_writable(storage_path('framework')) && is_writable(storage_path('logs'));
$checks['cache_writable'] = is_writable(base_path('bootstrap/cache'));
$checks['frontend_build'] = is_file(public_path('build/manifest.json'));
$checks['gd'] = extension_loaded('gd');
$checks['pdo_sqlite'] = extension_loaded('pdo_sqlite');
$checks['zip'] = extension_loaded('zip');
$checks['drive_storage_writable'] = is_writable(config('filesystems.disks.drive.root')) || (! is_dir(config('filesystems.disks.drive.root')) && is_writable(storage_path('app')));
$checks['drive_referenced_files'] = DriveFile::pluck('path')->every(fn ($path) => Storage::disk('drive')->exists($path));
$paths = Brand::whereNotNull('logo_path')->pluck('logo_path')
    ->merge(ContentImage::pluck('file_path'))->unique();
$media = app(MediaStorageService::class)->disk();
$missing = $paths->filter(fn ($path) => ! $media->exists($path))->count();
$checks['referenced_media'] = $missing === 0;
$checks['pending_media_cleanup'] = DB::table('media_deletions')->count() === 0;
$checks['retired_production_routes'] = ! Route::has('production.index');
$checks['active_super_admin'] = User::where('role', 'super_admin')->where('is_active', true)->exists();
$checks['valid_account_roles'] = ! User::whereNotIn('role', array_keys(User::ROLES))->exists();

echo json_encode([
    'result' => in_array(false, $checks, true) ? 'failed' : 'passed',
    'checks' => $checks,
    'brands' => Brand::count(),
    'contents' => ContentPlan::count(),
    'media_objects' => $paths->count(),
    'missing_media' => $missing,
    'drive_files' => DriveFile::count(),
    'mail_transport' => config('mail.default'),
    'timezone' => config('app.timezone'),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
exit(in_array(false, $checks, true) ? 1 : 0);
