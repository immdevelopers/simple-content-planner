<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StabilizationUpgradeTest extends TestCase
{
    public function test_existing_orchestrated_content_and_files_survive_the_additive_upgrade(): void
    {
        config(['database.connections.planner_upgrade' => [...config('database.connections.sqlite'), 'database' => ':memory:', 'url' => null]]);
        $database = DB::connection('planner_upgrade');
        $this->assertSame(':memory:', $database->getDatabaseName());
        Storage::fake('drive');
        $oldMigrations = array_values(array_filter(glob(database_path('migrations/*.php')), fn ($path) => ! str_contains($path, 'add_stabilization_fields')));
        $args = ['--database' => 'planner_upgrade', '--realpath' => true, '--force' => true];
        $this->assertSame(0, Artisan::call('migrate', $args + ['--path' => $oldMigrations]));
        $database->table('users')->insert(['id' => 501, 'name' => 'Synthetic upgrade', 'email' => 'upgrade@example.test', 'password' => 'fixture-only', 'role' => 'super_admin']);
        $database->table('brands')->insert(['id' => 502, 'user_id' => 501, 'name' => 'Existing brand', 'slug' => 'upgrade-brand']);
        $database->table('content_plans')->insert([
            'id' => 503, 'brand_id' => 502, 'posting_date' => '2026-12-25', 'posting_time' => '10:00',
            'type' => 'single', 'headline' => 'Existing plan', 'platforms' => '{"instagram":true,"tiktok":true}',
        ]);
        $database->table('drive_packages')->insert([
            'id' => 504, 'brand_id' => 502, 'created_by' => 501, 'content_plan_id' => 503,
            'title' => 'Existing plan', 'type' => 'single', 'status' => 'ready', 'platforms' => '["instagram","tiktok"]', 'caption' => 'Keep caption',
        ]);
        $database->table('team_workflows')->insert([
            'id' => 505, 'content_plan_id' => 503, 'package_id' => 504, 'stage' => 'ready', 'version' => 7,
            'brief_due_at' => '2026-12-23 10:00:00', 'publications' => '{"instagram":{"by":501,"at":"2026-12-25T10:00:00+07:00","url":"https://example.test/ig"}}',
        ]);
        $database->table('drive_files')->insert([
            'id' => 506, 'drive_package_id' => 504, 'uploaded_by' => 501, 'path' => 'keep/file.png', 'original_name' => 'file.png',
            'mime_type' => 'image/png', 'size' => 5, 'kind' => 'asset', 'position' => 1,
        ]);
        Storage::disk('drive')->put('keep/file.png', 'bytes');
        $workflow = $database->table('team_workflows')->find(505);
        $file = $database->table('drive_files')->find(506);
        $newMigration = database_path('migrations/2026_12_14_000001_add_stabilization_fields.php');
        $this->assertSame(0, Artisan::call('migrate', $args + ['--path' => [$newMigration]]));
        $workAfter = $database->table('team_workflows')->find(505);
        $this->assertNull($workAfter->brief_due_auto);
        $this->assertSame($workflow->brief_due_at, $workAfter->brief_due_at);
        $this->assertSame($workflow->publications, $workAfter->publications);
        $this->assertSame($workflow->version, $workAfter->version);
        $this->assertSame('Keep caption', $database->table('drive_packages')->find(504)->caption);
        $this->assertSame(1, $database->table('drive_packages')->find(504)->material_revision);
        $this->assertSame($file->path, $database->table('drive_files')->find(506)->path);
        $this->assertNull($database->table('content_plans')->find(503)->deleted_at);
        $this->assertSame('bytes', Storage::disk('drive')->get($file->path));
    }
}
