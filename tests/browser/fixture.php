<?php

use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

$root = dirname(__DIR__, 2);
$sandbox = getenv('SCP_BROWSER_SANDBOX');
if (! $sandbox || ! is_file($sandbox.'/browser.sqlite')) {
    throw new RuntimeException('An isolated browser-test database is required.');
}

if (PHP_SAPI === 'cli-server') {
    $path = realpath($root.'/public'.rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)));
    if ($path && str_starts_with($path, realpath($root.'/public').DIRECTORY_SEPARATOR)
        && is_file($path) && pathinfo($path, PATHINFO_EXTENSION) !== 'php') {
        return false;
    }
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useEnvironmentPath($sandbox)->useStoragePath($sandbox.'/storage');
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $sandbox.'/browser.sqlite') {
    throw new RuntimeException('Unexpected browser-test connection.');
}
$app->instance('vite', $app->make(Vite::class)->useHotFile($sandbox.'/unused-hot'));
config(['filesystems.disks.drive.root' => $sandbox.'/drive', 'filesystems.disks.public.root' => $sandbox.'/media']);

if (PHP_SAPI === 'cli-server') {
    $app->handleRequest(Request::capture());

    return;
}

if (($argv[1] ?? '') === 'inspect') {
    $plan = ContentPlan::with('teamWorkflow.package.files')->findOrFail((int) $argv[2]);
    echo json_encode([
        ...$plan->only(['headline', 'detail_html', 'platforms']),
        'stage' => $plan->teamWorkflow->stage,
        'version' => $plan->teamWorkflow->version,
        'publications' => $plan->teamWorkflow->publications,
        'package' => $plan->teamWorkflow->package?->toArray(),
    ], JSON_THROW_ON_ERROR);

    return;
}

if (($argv[1] ?? '') === 'inspect-zip') {
    $zip = new ZipArchive;
    if ($zip->open($sandbox.'/download.zip') !== true) {
        throw new RuntimeException('Test download did not contain a ZIP.');
    }
    $entries = [];
    for ($index = 0; $index < $zip->numFiles; $index++) {
        $name = $zip->getNameIndex($index);
        $entries[$name] = str_ends_with($name, '.txt') ? $zip->getFromIndex($index) : hash('sha256', $zip->getFromIndex($index));
    }
    $zip->close();
    echo json_encode($entries, JSON_THROW_ON_ERROR);

    return;
}

Artisan::call('migrate', ['--force' => true]);
$users = [];
foreach (['super_admin', 'copywriter', 'pic', 'uploader'] as $role) {
    $users[$role] = User::create([
        'name' => 'Browser '.$role, 'email' => $role.'@example.test', 'role' => $role,
        'password' => 'Browser-test-only-789', 'is_active' => true,
    ]);
}
$brand = $users['super_admin']->brands()->create(['name' => 'Browser QA', 'slug' => 'browser-qa']);
$users['super_admin']->brands()->create(['name' => 'Pesisir QA', 'slug' => 'pesisir-qa']);
$fixture = ['brand' => $brand->id, 'month' => now('Asia/Jakarta')->format('Y-m')];
foreach ([1, 7] as $version) {
    $plan = $brand->contentPlans()->create([
        'headline' => 'Brief versi '.$version, 'posting_date' => now('Asia/Jakarta')->startOfMonth()->addDays($version),
        'posting_time' => '18:30', 'type' => $version === 1 ? 'story' : 'single', 'platforms' => ['instagram' => true, 'tiktok' => $version === 1],
        'detail_html' => '<p>Brief awal.</p>',
    ]);
    $plan->teamWorkflow()->create(['version' => $version, 'writer_id' => $users['copywriter']->id]);
    $fixture['plan'.$version] = $plan->id;
}
echo json_encode($fixture, JSON_THROW_ON_ERROR);
