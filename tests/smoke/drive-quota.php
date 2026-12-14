<?php

// A real limited-memory filesystem fixture. No host media or database is mounted.
use App\Models\DrivePackage;
use App\Models\User;
use App\Services\DriveChunkUploadService;
use App\Services\DriveStorageService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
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
$volume = '/tmp/scp-quota';
$database = '/tmp/scp-quota.sqlite';
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $database
    || ! is_dir($volume) || disk_total_space($volume) > 1400 * 1048576) {
    throw new RuntimeException('Use the SQLite and capped tmpfs from the Drive quota test command.');
}
config(['filesystems.disks.drive.root' => $volume]);
$mode = $argv[1] ?? null;
$chunkSize = DriveChunkUploadService::CHUNK_BYTES;
$length = 512 * 1048576;
$parts = intdiv($length, $chunkSize);
$header = "\0\0\0\x18ftypmp42\0\0\0\0mp42isom";
$empty = str_repeat("\0", $chunkSize);
$first = $header.substr($empty, strlen($header));

if ($mode === 'zip') {
    $bundle = app(DriveStorageService::class)->bundle(DrivePackage::findOrFail($argv[2]));
    $zip = new ZipArchive;
    if ($zip->open($bundle) !== true || $zip->getFromName('caption.txt') !== 'Original caption') {
        throw new RuntimeException('ZIP integrity failed under concurrent upload pressure.');
    }
    $zip->close();
    unlink($bundle);
    exit;
}

if ($mode === 'upload' || $mode === 'resume') {
    [, , $packageId, $userId, $token] = $argv;
    $package = DrivePackage::findOrFail($packageId);
    $user = User::findOrFail($userId);
    $service = app(DriveChunkUploadService::class);
    $file = tempnam($volume, 'scp-quota-part-');
    $post = static function (int $index) use ($first, $empty, $file, $service, $package, $user, $token, $length, $parts): array {
        file_put_contents($file, $index === 0 ? $first : $empty);

        return $service->accept($package, $user, $token, [
            'size' => $length, 'count' => $parts, 'index' => $index, 'kind' => 'asset', 'name' => 'video.mp4',
        ], new UploadedFile($file, 'video.mp4', 'video/mp4', null, true));
    };
    try {
        if ($mode === 'resume') {
            if (! $post(0)['complete']) {
                throw new RuntimeException('Upload did not finalize after space was released.');
            }

            return;
        }
        for ($index = 0; $index < $parts - 1; $index++) {
            if ($post($index)['next_index'] !== $index + 1) {
                throw new RuntimeException('Unexpected part acknowledgement.');
            }
        }
        touch("$volume/ready-$userId");
        for ($attempt = 0; $attempt < 600 && ! is_file("$volume/finalize"); $attempt++) {
            clearstatcache();
            usleep(100000);
        }
        try {
            $post($parts - 1);
            throw new RuntimeException('Assembly should have been rejected on the capped volume.');
        } catch (RuntimeException $error) {
            if (! str_contains($error->getMessage(), 'Ruang penyimpanan belum cukup')) {
                throw $error;
            }
            $directory = 'chunk-uploads/'.$user->id.'/'.$token;
            $manifest = json_decode(Storage::disk('drive')->get($directory.'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
            if ($manifest['next_index'] !== $parts || ! Storage::disk('drive')->exists($directory.'/'.($parts - 1).'.part')) {
                throw new RuntimeException('Accepted parts disappeared.');
            }
        }
    } finally {
        unlink($file);
    }
    exit;
}

touch($database);
if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException('Drive quota migration failed.');
}
$actors = [];
$packages = [];
$tokens = [];
foreach (['a', 'b'] as $key) {
    $actors[$key] = User::create(['name' => $key, 'email' => "$key@quota.example.test", 'password' => 'Quota smoke only', 'role' => 'super_admin', 'is_active' => true]);
    $brand = $actors[$key]->brands()->create(['name' => "Quota $key", 'slug' => "quota-$key"]);
    $packages[$key] = $brand->drivePackages()->create([
        'created_by' => $actors[$key]->id, 'title' => "Quota $key", 'status' => 'draft', 'caption' => 'Original caption', 'type' => 'story', 'platforms' => [],
    ]);
    $tokens[$key] = (string) Str::uuid();
}
$disk = Storage::disk('drive');
$disk->makeDirectory('existing');
$original = fopen($disk->path('existing/keep.bin'), 'wb');
ftruncate($original, 64 * 1048576);
fclose($original);
$packages['a']->files()->create([
    'uploaded_by' => $actors['a']->id, 'path' => 'existing/keep.bin', 'kind' => 'attachment', 'size' => 64 * 1048576,
    'position' => 1, 'original_name' => 'keep.bin', 'mime_type' => 'application/octet-stream',
]);
$spawn = static fn (string ...$args) => proc_open([PHP_BINARY, __FILE__, ...$args], [STDIN, STDOUT, STDERR], $pipes);
$upload = static fn (string $mode, string $key) => $spawn($mode, (string) $packages[$key]->id, (string) $actors[$key]->id, $tokens[$key]);
$processes = [$upload('upload', 'a'), $upload('upload', 'b')];
for ($attempt = 0; $attempt < 600; $attempt++) {
    clearstatcache();
    if (collect($actors)->every(fn ($actor) => is_file("$volume/ready-{$actor->id}"))) {
        break;
    }
    usleep(100000);
}
if ($attempt === 600) {
    throw new RuntimeException('Parallel uploads failed before capacity could be tested.');
}
$processes[] = $spawn('zip', (string) $packages['a']->id);
touch("$volume/finalize");
foreach ($processes as $process) {
    if (! is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException('Quota worker failed.');
    }
}
if ($packages['a']->files()->count() !== 1 || $packages['b']->files()->exists()) {
    throw new RuntimeException('A rejected assembly committed metadata.');
}
app(DriveChunkUploadService::class)->cancel($packages['b'], $actors['b'], $tokens['b']);
if (proc_close($upload('resume', 'a')) !== 0) {
    throw new RuntimeException('Resume failed after reclaiming storage.');
}
$saved = $packages['a']->files()->where('upload_token', $tokens['a'])->sole();
$expected = hash_init('sha256');
hash_update($expected, $first);
for ($index = 1; $index < $parts; $index++) {
    hash_update($expected, $empty);
}
if ($saved->size !== $length || hash_file('sha256', $disk->path($saved->path)) !== hash_final($expected)
    || ! $disk->exists('existing/keep.bin')) {
    throw new RuntimeException('Recovered upload or existing file integrity failed.');
}
echo 'Two 512 MiB uploads, concurrent ZIP, safe quota rejection and byte-exact resume passed.'.PHP_EOL;
