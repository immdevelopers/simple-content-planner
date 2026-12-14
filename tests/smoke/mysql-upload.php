<?php

// Requires an ephemeral container and the dedicated MySQL smoke database.
use App\Models\DrivePackage;
use App\Models\TeamWorkflow;
use App\Models\User;
use App\Services\DriveFileUploadService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->useEnvironmentPath('/tmp');
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
});
if (DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'scp_audit_workflow') {
    throw new RuntimeException('Use the isolated MySQL workflow smoke database.');
}
config(['filesystems.disks.drive.root' => '/tmp/scp-mysql-upload']);
$bytes = str_repeat('a', 4 * 1024 * 1024);
if (($argv[1] ?? '') === 'worker') {
    [$script, $mode, $package, $user, $token] = $argv;
    $path = tempnam('/tmp', 'upload-');
    file_put_contents($path, $bytes);
    try {
        app(DriveFileUploadService::class)->store(DrivePackage::findOrFail($package), User::findOrFail($user),
            [new UploadedFile($path, 'smoke.txt', 'text/plain', null, true)], 'attachment', $token);
    } finally {
        unlink($path);
    }
    exit;
}

if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException('Isolated MySQL migration failed.');
}
$owner = User::create([
    'email' => 'concurrent@example.test', 'name' => 'Concurrent QA', 'password' => 'Synthetic test only',
    'role' => 'super_admin', 'is_active' => true,
]);
$brand = $owner->brands()->create(['name' => 'Concurrent brand', 'slug' => 'concurrent-brand']);
$package = $brand->drivePackages()->create([
    'created_by' => $owner->id, 'title' => 'Concurrent receipt', 'type' => 'other', 'status' => 'draft', 'platforms' => [],
]);
$token = (string) Str::uuid();
$processes = [];
for ($worker = 0; $worker < 2; $worker++) {
    $processes[] = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $package->id, (string) $owner->id, $token],
        [STDIN, STDOUT, STDERR], $pipes);
}
foreach ($processes as $process) {
    if (! is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException('A concurrent upload request failed.');
    }
}
$file = $package->files()->sole();
if ($package->fresh()->material_revision !== 2 || $file->position !== 1 || $file->upload_digest !== hash('sha256', $bytes)
    || count(Storage::disk('drive')->allFiles('uploads')) !== 1) {
    throw new RuntimeException('Concurrent receipt created a duplicate or lost data.');
}

$plan = $brand->contentPlans()->create([
    'headline' => 'MySQL due expression', 'type' => 'story', 'posting_date' => '2026-12-20', 'posting_time' => '00:10',
    'platforms' => ['instagram' => true],
]);
$plan->teamWorkflow()->create(['stage' => 'brief']);
$due = DB::table('team_workflows')->join('content_plans', 'content_plans.id', '=', 'team_workflows.content_plan_id')
    ->where('content_plan_id', $plan->id)->selectRaw(TeamWorkflow::dueSql().' AS due')->value('due');
if (! is_string($due) || date_create_immutable($due)->format('Y-m-d H:i:s') !== '2026-12-18 00:10:00') {
    throw new RuntimeException('MySQL effective due date differs from the intended Jakarta deadline: '.json_encode($due));
}
echo 'MySQL migration, concurrent 4 MiB receipt, object digest and effective due date passed.'.PHP_EOL;
