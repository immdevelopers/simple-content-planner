<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\DriveFile;
use App\Models\DrivePackage;
use App\Models\User;
use App\Services\DriveChunkUploadService;
use App\Services\DriveStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DriveChunkUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $pic;

    private DrivePackage $package;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('drive');
        $this->pic = User::factory()->create(['role' => 'pic']);
        $this->package = Brand::factory()->create()->drivePackages()->create(['created_by' => $this->pic->id, 'title' => 'QA large video', 'type' => 'story', 'status' => 'draft', 'caption' => 'Final caption', 'platforms' => ['instagram']]);
        $this->actingAs($this->pic);
    }

    private function chunk(string $token, string $bytes, int $size, int $index = 0, array $changes = [], ?DrivePackage $package = null)
    {
        return $this->postJson(route('drive.files.chunks', [$package ?? $this->package, $token]), array_replace([
            'kind' => 'asset', 'name' => 'final.mp4', 'size' => $size, 'count' => (int) ceil($size / DriveChunkUploadService::CHUNK_BYTES), 'index' => $index,
            'chunk' => UploadedFile::fake()->createWithContent('part.bin', $bytes),
        ], $changes));
    }

    public function test_reassembles_original_bytes_and_retries_do_not_duplicate_a_file_even_after_ready(): void
    {
        $token = (string) Str::uuid();
        $first = str_repeat('a', DriveChunkUploadService::CHUNK_BYTES);
        $last = "\0last bytes\xff";
        $size = strlen($first.$last);
        $this->chunk($token, $first, $size)->assertOk()->assertJson(['complete' => false, 'next_index' => 1]);
        $this->assertDatabaseCount('drive_files', 0);
        $this->chunk($token, $first, $size)->assertOk()->assertJsonPath('next_index', 1);
        $this->chunk($token, $last, $size, 1)->assertCreated()->assertJson(['complete' => true, 'next_index' => 2]);
        $file = DriveFile::sole();
        $this->assertSame($size, $file->size);
        $this->assertSame(hash('sha256', $first.$last), hash('sha256', Storage::disk('drive')->get($file->path)));
        $this->assertSame([], Storage::disk('drive')->directories('chunk-uploads/'.$this->pic->id));
        $this->package->update(['status' => 'ready']);
        $this->chunk($token, $first, $size)->assertCreated()->assertJsonPath('complete', true);
        $this->chunk($token, $first, $size, 0, ['name' => 'different.mp4'])->assertUnprocessable();
        $this->assertDatabaseCount('drive_files', 1);
        $this->get($file->downloadUrl())->assertOk();
        $this->get($this->package->browserUrl())->assertOk()->assertSee('final.mp4');
    }

    public function test_cancelling_a_partial_upload_releases_its_slot_without_removing_saved_files(): void
    {
        $token = (string) Str::uuid();
        $first = str_repeat('a', DriveChunkUploadService::CHUNK_BYTES);
        $size = strlen($first) + 1;
        $this->chunk($token, $first, $size)->assertOk();
        $different = $this->package->brand->drivePackages()->create([
            'created_by' => $this->pic->id, 'title' => 'Other package', 'type' => 'story', 'status' => 'draft', 'platforms' => ['instagram'],
        ]);
        $cancel = fn (DrivePackage $package, string $id) => route('drive.files.chunks.destroy', [$package, $id]);
        $this->deleteJson($cancel($different, $token))->assertForbidden();
        $this->deleteJson($cancel($this->package, $token))->assertNoContent();
        $this->deleteJson($cancel($this->package, $token))->assertNoContent();
        $this->chunk($token, $first, $size)->assertGone();

        $replacement = (string) Str::uuid();
        $this->chunk($replacement, $first, $size)->assertOk();
        $this->chunk($replacement, 'b', $size, 1)->assertCreated();
        $this->deleteJson($cancel($this->package, $replacement))->assertNoContent();
        $this->assertDatabaseHas('drive_files', ['upload_token' => $replacement]);
    }

    public function test_chunk_order_metadata_owner_and_package_are_checked_before_assembly(): void
    {
        $token = (string) Str::uuid();
        $bytes = str_repeat('a', DriveChunkUploadService::CHUNK_BYTES);
        $size = strlen($bytes) + 1;
        $this->chunk($token, 'z', $size, 1)->assertUnprocessable();
        $this->chunk($token, $bytes, $size)->assertOk();
        $this->chunk($token, 'z', $size, 1, ['name' => 'changed.mp4'])->assertUnprocessable();
        $this->chunk($token, str_repeat('b', strlen($bytes)), $size)->assertUnprocessable();
        $this->chunk($token, 'zz', $size, 1)->assertUnprocessable();
        $other = $this->package->replicate();
        $other->save();
        $this->chunk($token, $bytes, $size, 0, [], $other)->assertUnprocessable();
        $this->actingAs(User::factory()->create(['role' => 'pic']));
        $this->chunk($token, 'z', $size, 1)->assertUnprocessable();
        $this->assertDatabaseCount('drive_files', 0);
        $this->actingAs($this->pic);
        $this->chunk($token, 'z', $size, 1)->assertCreated();
        $this->actingAs(User::factory()->create(['role' => 'pic']));
        $this->chunk($token, $bytes, $size)->assertForbidden();
        $this->assertDatabaseCount('drive_files', 1);
    }

    public function test_changed_chunk_count_cannot_reset_valid_upload_progress(): void
    {
        $token = (string) Str::uuid();
        $bytes = str_repeat('a', DriveChunkUploadService::CHUNK_BYTES);
        $size = strlen($bytes) * 2 + 1;
        $this->chunk($token, $bytes, $size)->assertOk();
        $this->chunk($token, $bytes, $size, 1)->assertOk();
        $this->chunk($token, 'x', 1)->assertUnprocessable();
        $this->chunk($token, 'z', $size, 2)->assertCreated();
        $this->assertDatabaseCount('drive_files', 1);
        $this->assertSame($size, DriveFile::sole()->size);
    }

    public function test_all_existing_role_and_active_account_guards_apply_to_chunks(): void
    {
        foreach (['copywriter', 'uploader'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->chunk((string) Str::uuid(), 'a', 1)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'pic', 'is_active' => false]));
        $this->chunk((string) Str::uuid(), 'a', 1)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->chunk((string) Str::uuid(), 'a', 1)->assertCreated();
    }

    public function test_final_validation_retains_size_thumbnail_and_package_limits(): void
    {
        $this->chunk((string) Str::uuid(), 'a', 536870913)->assertUnprocessable();
        $this->chunk((string) Str::uuid(), 'not an image', 12, 0, ['kind' => 'thumbnail'])->assertUnprocessable();
        $this->assertSame([], Storage::disk('drive')->directories('chunk-uploads/'.$this->pic->id));
        config(['drive.package_max_bytes' => 10]);
        $this->chunk((string) Str::uuid(), str_repeat('a', 20), 20)->assertUnprocessable();
        $this->assertDatabaseCount('drive_files', 0);
        $this->assertSame([], Storage::disk('drive')->directories('chunk-uploads/'.$this->pic->id));
        $this->postJson(route('drive.files.store', $this->package), ['kind' => ['asset'], 'files' => [UploadedFile::fake()->createWithContent('one.txt', 'x')]])->assertUnprocessable();
    }

    public function test_state_change_during_upload_prevents_final_write_and_clears_temporary_parts(): void
    {
        $token = (string) Str::uuid();
        $bytes = str_repeat('a', DriveChunkUploadService::CHUNK_BYTES);
        $this->chunk($token, $bytes, strlen($bytes) + 1)->assertOk();
        $this->package->update(['status' => 'ready']);
        $this->chunk($token, 'z', strlen($bytes) + 1, 1)->assertUnprocessable();
        $this->assertDatabaseCount('drive_files', 0);
        $this->assertSame([], Storage::disk('drive')->directories('chunk-uploads/'.$this->pic->id));
    }

    public function test_failed_metadata_write_can_retry_without_orphans_or_duplicates(): void
    {
        $fail = true;
        DriveFile::creating(function () use (&$fail): void {
            if ($fail) {
                $fail = false;
                throw new \RuntimeException('Temporary metadata failure');
            }
        });
        $token = (string) Str::uuid();
        $this->chunk($token, 'original', 8)->assertStatus(503);
        $this->assertDatabaseCount('drive_files', 0);
        $this->assertSame([], Storage::disk('drive')->allFiles('uploads'));
        $this->chunk($token, 'original', 8)->assertCreated();
        $this->assertDatabaseCount('drive_files', 1);
        $this->assertSame('original', Storage::disk('drive')->get(DriveFile::sole()->path));
    }

    public function test_unfinished_upload_quota_is_bounded_and_expired_parts_are_pruned(): void
    {
        $bytes = str_repeat('a', DriveChunkUploadService::CHUNK_BYTES);
        $tokens = [];
        for ($i = 0; $i < 3; $i++) {
            $tokens[] = $token = (string) Str::uuid();
            $this->chunk($token, $bytes, strlen($bytes) + 1)->assertOk();
        }
        $this->chunk((string) Str::uuid(), $bytes, strlen($bytes) + 1)->assertUnprocessable();
        $path = 'chunk-uploads/'.$this->pic->id.'/'.$tokens[0];
        touch(Storage::disk('drive')->path($path.'/manifest.json'), time() - 90000);
        $this->chunk((string) Str::uuid(), $bytes, strlen($bytes) + 1)->assertOk();
        $this->assertFalse(Storage::disk('drive')->directoryExists($path));
        foreach (Storage::disk('drive')->directories('chunk-uploads/'.$this->pic->id) as $directory) {
            touch(Storage::disk('drive')->path($directory.'/manifest.json'), time() - 90000);
        }
        $this->artisan('media:cleanup')->assertExitCode(0);
        $this->assertSame([], Storage::disk('drive')->directories('chunk-uploads/'.$this->pic->id));
    }

    public function test_retry_recovers_from_corrupt_or_incomplete_temporary_manifest(): void
    {
        $bytes = str_repeat('a', DriveChunkUploadService::CHUNK_BYTES);
        foreach (['{"metadata":', '{"metadata":{},"next_index":"invalid"}'] as $corrupt) {
            $token = (string) Str::uuid();
            $size = strlen($bytes) + 1;
            $this->chunk($token, $bytes, $size)->assertOk();
            $directory = 'chunk-uploads/'.$this->pic->id.'/'.$token;
            Storage::disk('drive')->put($directory.'/manifest.json', $corrupt);
            $this->chunk($token, $bytes, $size)->assertOk()->assertJsonPath('next_index', 1);
            $this->chunk($token, 'z', $size, 1)->assertCreated();
            $file = DriveFile::where('upload_token', $token)->sole();
            $this->assertSame(hash('sha256', $bytes.'z'), hash('sha256', Storage::disk('drive')->get($file->path)));
            $this->assertFalse(Storage::disk('drive')->directoryExists($directory));
        }
    }

    public function test_exact_four_mib_upload_retry_checks_bytes_without_advancing_position_or_revision(): void
    {
        $url = route('drive.files.store', $this->package);
        $token = (string) Str::uuid();
        $data = fn (string $bytes, string $id) => [
            'kind' => 'attachment', 'upload_token' => $id,
            'files' => [UploadedFile::fake()->createWithContent('payload.txt', $bytes)],
        ];
        $bytes = str_repeat('a', 4 * 1024 * 1024);
        $this->postJson($url, $data($bytes, $token))->assertCreated();
        $revision = $this->package->fresh()->material_revision;
        $this->postJson($url, $data($bytes, $token))->assertCreated();
        $this->postJson($url, $data('b'.substr($bytes, 1), $token))->assertUnprocessable();
        $this->assertSame($revision, $this->package->fresh()->material_revision);
        $this->assertSame(1, $this->package->files()->count());
        $this->assertSame(1, $this->package->files()->firstOrFail()->position);
        $this->postJson($url, $data($bytes, (string) Str::uuid()))->assertCreated();
        $this->assertSame([1, 2], $this->package->files()->pluck('position')->all());
    }

    public function test_insufficient_volume_space_during_assembly_preserves_received_parts(): void
    {
        $first = str_repeat('a', DriveChunkUploadService::CHUNK_BYTES);
        $size = strlen($first) + 1;
        $token = (string) Str::uuid();
        $this->chunk($token, $first, $size)->assertOk();
        $this->partialMock(DriveStorageService::class, function ($mock) use ($size): void {
            $mock->shouldReceive('requireSpace')->with(1, \Mockery::type('string'))->once();
            $mock->shouldReceive('requireSpace')->with($size, \Mockery::type('string'))->once()
                ->andThrow(new \RuntimeException('Simulated full volume'));
        });
        $this->chunk($token, 'z', $size, 1)->assertStatus(503);
        $directory = 'chunk-uploads/'.$this->pic->id.'/'.$token;
        Storage::disk('drive')->assertExists([$directory.'/0.part', $directory.'/1.part', $directory.'/manifest.json']);
        Storage::disk('drive')->assertMissing($directory.'/assembled');
        $this->assertSame(0, $this->package->files()->count());
        $this->forgetMock(DriveStorageService::class);
        $this->chunk($token, $first, $size)->assertCreated();
        $this->assertSame(1, $this->package->files()->count());
    }
}
