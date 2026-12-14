<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'scp_release_lab'
    || ! preg_match('/^scp-rv-[a-f0-9]+-db(?:-restore)?$/D', config('database.connections.mysql.host'))) {
    throw new RuntimeException('This fixture requires the local release lab.');
}

$mode = $argv[1];
$stage = $argv[2] ?? 'a';
$drive = Storage::disk('drive');
$plan = static function (int $id, string $headline, string $stage = 'brief', int $delay = -3600): void {
    DB::table('content_plans')->insert([
        'id' => $id, 'brand_id' => 1, 'headline' => $headline, 'posting_date' => now('Asia/Jakarta')->toDateString(),
        'posting_time' => '23:55', 'type' => 'carousel', 'platforms' => '{"instagram":true,"tiktok":true}', 'is_made' => $stage === 'published',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('team_workflows')->insert([
        'id' => $id, 'content_plan_id' => $id, 'writer_id' => 2, 'producer_id' => 3, 'uploader_id' => 4,
        'stage' => $stage, 'brief_due_at' => now()->addSeconds($delay), 'created_at' => now(), 'updated_at' => now(),
    ]);
};
$media = static function (int $id, bool $deferred = false) use ($drive): void {
    $path = "release-lab/clean-$id.txt";
    $drive->put($path, "fixture $id");
    DB::table('media_deletions')->insert([
        'id' => $id, 'object_key' => $path, 'storage_disk' => 'drive', 'attempts' => 0,
        'created_at' => now(), 'updated_at' => now(),
        ...($deferred ? ['retry_at' => now()->addDay()] : []),
    ]);
};

switch ($mode) {
    case 'seed':
        foreach (['super_admin', 'copywriter', 'pic', 'uploader'] as $role) {
            User::create(['name' => "Release $role", 'email' => "$role@example.test", 'role' => $role,
                'password' => 'Release-Lab-Only-4529', 'is_active' => true]);
        }
        DB::table('brands')->insert(['id' => 1, 'user_id' => 1, 'default_uploader_id' => 4, 'name' => 'Release lab brand', 'slug' => 'release-lab-brand']);
        $plan(11, 'A deadline');
        $media(11);
        break;
    case 'cycle':
        $id = (int) $stage;
        $plan($id, "Real scheduler cycle $id");
        $media($id);
        break;
    case 'candidate':
        $plan(31, 'Archive sentinel', 'production', 7200);
        DB::table('team_workflows')->where('id', 31)->update(['production_due_at' => now()->addHours(2), 'brief_revision' => 1]);
        $plan(32, 'Partial publication', 'ready');
        $plan(33, 'Full publication', 'published');
        $plan(34, 'Material still uploading', 'materials');
        $plan(35, 'Editing caption', 'materials');
        $media(31, deferred: true);
        DB::table('drive_folders')->insert(['id' => 1, 'brand_id' => 1, 'created_by' => 3, 'name' => 'Final']);
        foreach ([32, 33, 34, 35] as $id) {
            $ready = $id <= 33;
            DB::table('drive_packages')->insert([
                'id' => $id, 'brand_id' => 1, 'folder_id' => 1, 'content_plan_id' => $id, 'created_by' => 3,
                'ready_by' => $ready ? 3 : null, 'title' => "Carousel $id", 'type' => 'carousel', 'status' => $ready ? 'ready' : 'draft',
                'platforms' => '{"instagram":true,"tiktok":true}', 'caption' => "Slide $id\n\nBaris kedua #lab",
                'material_revision' => 4, 'ready_at' => $ready ? now() : null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('team_workflows')->where('id', $id)->update(['package_id' => $id]);
        }
        $picture = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jOhkAAAAASUVORK5CYII=');
        foreach ([1, 2] as $position) {
            $path = "release-lab/slide-$position.png";
            $drive->put($path, $picture);
            DB::table('drive_files')->insert(['id' => $position, 'drive_package_id' => 32, 'uploaded_by' => 3, 'path' => $path,
                'position' => $position, 'original_name' => "slide-$position.png", 'mime_type' => 'image/png', 'size' => strlen($picture),
                'kind' => 'slide', 'upload_digest' => hash('sha256', $picture), 'created_at' => now(), 'updated_at' => now()]);
        }
        Storage::disk('public')->put('release-lab/planner.png', $picture);
        DB::table('content_images')->insert(['id' => 1, 'content_plan_id' => 32, 'file_path' => 'release-lab/planner.png',
            'original_name' => 'planner.png', 'mime_type' => 'image/png', 'file_size' => strlen($picture), 'sort_order' => 1]);
        // Completed publication history is independent from the flow exercised over HTTP.
        $publication = ['by' => 4, 'at' => now()->toISOString(), 'url' => null];
        DB::table('team_workflows')->where('id', 33)->update(['publications' => json_encode(['instagram' => $publication, 'tiktok' => $publication])]);
        break;
    case 'state':
        $tables = ['users', 'brands', 'content_plans', 'content_images', 'drive_folders', 'drive_packages', 'drive_files', 'team_workflows',
            'team_workflow_events', 'team_notices', 'media_deletions'];
        $data = [];
        foreach ($tables as $table) {
            $data[$table] = DB::table($table)->orderBy('id')->get()->map(function ($row) {
                unset($row->password, $row->remember_token);

                return $row;
            });
        }
        foreach (['drive', 'public'] as $disk) {
            $files = Storage::disk($disk)->allFiles();
            sort($files);
            $data['files'][$disk] = [];
            foreach ($files as $file) {
                if (! str_ends_with($file, '/.lock')) {
                    $data['files'][$disk][$file] = hash_file('sha256', Storage::disk($disk)->path($file));
                }
            }
        }
        echo json_encode($data, JSON_THROW_ON_ERROR);
        break;
    case 'zip':
        $zip = new ZipArchive;
        if ($zip->open('/lab/download.zip') !== true) {
            throw new RuntimeException('Expected an HTTP-generated ZIP.');
        }
        $entries = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);
            $bytes = $zip->getFromIndex($index);
            $entries[$name] = str_ends_with($name, '.txt') ? $bytes : hash('sha256', $bytes);
        }
        echo json_encode($entries, JSON_THROW_ON_ERROR);
        break;
    default:
        throw new InvalidArgumentException('Unknown fixture operation.');
}
