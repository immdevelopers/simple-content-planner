<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\ContentType;
use App\Models\DrivePackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoryContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_brands_include_story_without_duplicate_defaults(): void
    {
        $brand = Brand::factory()->create();
        ContentType::ensureDefaults($brand);
        $this->assertSame(['carousel', 'reels', 'single', 'story'], $brand->contentTypes()->pluck('slug')->all());
        $this->assertDatabaseHas('content_types', ['brand_id' => $brand->id, 'slug' => 'story', 'name' => 'Story', 'is_default' => true]);
    }

    public function test_migration_backfills_existing_brands_and_preserves_custom_story_types(): void
    {
        $legacy = Brand::factory()->create();
        $legacy->contentTypes()->where('slug', 'story')->delete();
        $custom = Brand::factory()->create();
        $custom->contentTypes()->where('slug', 'story')->update(['name' => 'Story Campaign', 'is_default' => false, 'sort_order' => 90]);
        $migration = require database_path('migrations/2026_11_28_000002_add_story_content_type.php');
        $migration->up();
        $migration->up();
        $this->assertDatabaseHas('content_types', ['brand_id' => $legacy->id, 'slug' => 'story', 'name' => 'Story', 'sort_order' => 40]);
        $this->assertDatabaseHas('content_types', ['brand_id' => $custom->id, 'slug' => 'story', 'name' => 'Story Campaign', 'is_default' => false, 'sort_order' => 90]);
        $this->assertSame(1, $legacy->contentTypes()->where('slug', 'story')->count());
        $this->assertSame(1, $custom->contentTypes()->where('slug', 'story')->count());
    }

    public function test_story_can_be_saved_filtered_previewed_and_linked_to_drive(): void
    {
        $writer = User::factory()->create(['role' => 'copywriter']);
        $brand = Brand::factory()->create();
        $this->actingAs($writer)->post(route('contents.store', $brand), [
            'posting_date' => '2026-11-28', 'posting_time' => '10:15', 'type' => 'story',
            'headline' => 'Story peluncuran', 'platforms' => ['instagram' => '1', 'tiktok' => '0'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $story = ContentPlan::firstOrFail();
        $other = ContentPlan::factory()->for($brand)->create(['type' => 'reels', 'posting_date' => '2026-11-28']);
        $this->get(route('brands.workspace', ['brand' => $brand, 'year' => 2026, 'month' => 11, 'type' => 'story']))
            ->assertOk()->assertViewHas('plans', fn ($plans) => $plans->modelKeys() === [$story->id]);
        $this->get(route('brands.workspace', ['brand' => $brand, 'year' => 2026, 'month' => 11, 'view' => 'feed', 'type' => 'story']))
            ->assertOk()->assertSee('href="#i-story"', false);
        $this->get(route('contents.detail', $story))->assertOk()->assertSee('Story peluncuran')->assertSee('Story');
        $this->get(route('brands.index', ['period' => '2026-11']))->assertOk()
            ->assertViewHas('calendarPlans', fn ($plans) => $plans->firstWhere('id', $story->id)['type'] === 'Story');
        $this->actingAs(User::factory()->create(['role' => 'pic']))->post(route('drive.packages.store', $brand), [
            'brand_id' => $brand->id, 'planner_month' => '2026-11', 'content_plan_id' => $story->id, 'caption' => 'Caption Story',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('story', DrivePackage::firstOrFail()->type);
        $this->assertSame($story->id, DrivePackage::firstOrFail()->content_plan_id);
    }

    public function test_story_handoff_accepts_images_and_videos_but_not_other_primary_files(): void
    {
        Storage::fake('drive');
        $pic = User::factory()->create(['role' => 'pic']);
        $brand = Brand::factory()->create();
        $this->actingAs($pic);
        foreach (['image/png', 'video/mp4', 'application/pdf'] as $mime) {
            $package = $brand->drivePackages()->create(['created_by' => $pic->id, 'title' => 'Story', 'type' => 'story',
                'status' => 'draft', 'platforms' => ['instagram'], 'caption' => 'Caption Story']);
            $path = 'uploads/story-'.$package->id;
            Storage::disk('drive')->put($path, 'QA fixture');
            $package->files()->create(['uploaded_by' => $pic->id, 'path' => $path, 'original_name' => 'story-asset',
                'mime_type' => $mime, 'size' => 10, 'kind' => 'asset', 'position' => 1]);
            $response = $this->patch(route('drive.packages.state', $package), ['state' => 'ready']);
            if ($mime === 'application/pdf') {
                $response->assertSessionHasErrors('drive');
                $this->assertSame('draft', $package->fresh()->status);
            } else {
                $response->assertSessionHasNoErrors();
                $this->assertSame('ready', $package->fresh()->status);
            }
        }
    }
}
