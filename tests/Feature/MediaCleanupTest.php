<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use App\Services\ImageOptimizationService;
use App\Services\MediaCleanupService;
use App\Services\MediaStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class MediaCleanupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['filesystems.media_disk' => 'public', 'filesystems.media_visibility' => 'private']);
    }

    public function test_storage_failure_during_deletion_is_persisted_and_can_be_retried(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $plan = ContentPlan::factory()->for($brand)->create();
        foreach (['first.png', 'unavailable.png'] as $index => $path) {
            Storage::disk('public')->put($path, 'fixture');
            $plan->images()->create(['file_path' => $path, 'original_name' => $path, 'mime_type' => 'image/png', 'file_size' => 7, 'sort_order' => $index]);
        }
        $this->partialMock(MediaStorageService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('deleteObject')->with('unavailable.png')->once()->andThrow(new RuntimeException('Simulated storage outage'));
        });
        $this->actingAs($user)->delete(route('contents.destroy', $plan))->assertRedirect()->assertSessionHas('status');
        $this->assertDatabaseMissing('content_plans', ['id' => $plan->id]);
        $this->assertDatabaseCount('content_images', 0);
        $this->assertDatabaseHas('media_deletions', ['object_key' => 'unavailable.png', 'attempts' => 1]);
        Storage::disk('public')->assertMissing('first.png');
        Storage::disk('public')->assertExists('unavailable.png');
        $cleanup = new MediaCleanupService(new MediaStorageService(app(ImageOptimizationService::class)));
        $this->assertSame(0, $cleanup->flush());
        Storage::disk('public')->assertMissing('unavailable.png');
        $this->assertDatabaseCount('media_deletions', 0);
    }

    public function test_database_rollback_keeps_files_and_does_not_queue_deletion(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create(['logo_path' => 'keep-logo.png']);
        Storage::disk('public')->put('keep-logo.png', 'fixture');
        Brand::deleting(function (): void {
            throw new RuntimeException('Simulated database failure');
        });
        $this->actingAs($user)->delete(route('brands.destroy', $brand))->assertSessionHasErrors('brand');
        $this->assertDatabaseHas('brands', ['id' => $brand->id]);
        $this->assertDatabaseCount('media_deletions', 0);
        Storage::disk('public')->assertExists('keep-logo.png');
    }

    public function test_cleanup_command_is_safe_to_repeat(): void
    {
        app(MediaCleanupService::class)->queue(['already-missing.png']);
        $this->artisan('media:cleanup')->assertSuccessful();
        $this->artisan('media:cleanup')->assertSuccessful();
        $this->assertDatabaseCount('media_deletions', 0);
    }
}
