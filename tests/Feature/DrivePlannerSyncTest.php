<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\DrivePackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DrivePlannerSyncTest extends TestCase
{
    use RefreshDatabase;

    private function selection(ContentPlan $plan, array $extra = []): array
    {
        return ['brand_id' => $plan->brand_id, 'planner_month' => $plan->posting_date->format('Y-m'), 'content_plan_id' => $plan->id, 'caption' => 'Caption siap publish', ...$extra];
    }

    public function test_picker_only_returns_the_selected_brand_month_and_includes_platform_and_schedule(): void
    {
        $brand = Brand::factory()->create();
        $one = ContentPlan::factory()->for($brand)->create(['headline' => 'Reels November', 'type' => 'reels', 'posting_date' => '2026-11-25', 'posting_time' => '19:30', 'platforms' => ['instagram' => true, 'tiktok' => true, 'facebook' => false]]);
        ContentPlan::factory()->for($brand)->create(['headline' => 'Carousel Desember', 'posting_date' => '2026-12-04']);
        ContentPlan::factory()->create(['headline' => 'Brand lain', 'posting_date' => '2026-11-25']);
        foreach (array_keys(User::ROLES) as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->getJson(route('drive.planner-options', ['brand' => $brand, 'month' => '2026-11']))->assertOk()
                ->assertJsonCount(2, 'months')->assertJsonCount(1, 'plans')->assertJsonPath('plans.0.id', $one->id)->assertJsonPath('plans.0.type', 'video')
                ->assertJsonPath('plans.0.platforms', ['instagram', 'tiktok'])->assertJsonPath('plans.0.posting_time', '19:30');
        }
        $this->getJson(route('drive.planner-options', ['brand' => $brand, 'month' => '2026-13']))->assertUnprocessable();
        $this->getJson(route('drive.planner-options', ['brand' => $brand, 'month' => '2027-01']))->assertOk()->assertJsonCount(0, 'plans');
        $this->getJson(route('drive.planner-options', Brand::factory()->create()))->assertOk()->assertJsonCount(0, 'months')->assertJsonCount(0, 'plans');
    }

    public function test_creating_a_package_derives_all_metadata_from_planner_and_ignores_manual_fields(): void
    {
        $pic = User::factory()->create(['role' => 'pic']);
        $plan = ContentPlan::factory()->create(['headline' => str_repeat('é', 255), 'type' => 'reels', 'posting_date' => '2026-12-09', 'posting_time' => '08:30', 'platforms' => ['tiktok' => true, 'instagram' => false]]);
        $this->actingAs($pic)->post(route('drive.packages.store', $plan->brand), $this->selection($plan, ['title' => 'Judul palsu', 'type' => 'carousel', 'posting_date' => '2027-01-01', 'platforms' => ['facebook'], 'instructions' => 'Jangan disimpan']))->assertSessionHasNoErrors();
        $package = DrivePackage::firstOrFail();
        $this->assertSame($plan->headline, $package->title);
        $this->assertSame('video', $package->type);
        $this->assertSame('2026-12-09', $package->posting_date->format('Y-m-d'));
        $this->assertSame('08:30', $package->posting_time);
        $this->assertSame(['tiktok'], $package->platforms);
        $this->assertSame($plan->id, $package->content_plan_id);
        $this->assertSame('Caption siap publish', $package->caption);
        $this->assertNull($package->instructions);
        $this->get($package->browserUrl())->assertOk()->assertSee($plan->headline)->assertSee('08:30 WIB')->assertDontSee('Panduan publish')->assertDontSee('drive-package-instructions', false);
    }

    public function test_required_selection_rejects_wrong_month_cross_brand_and_wrong_folder(): void
    {
        $plan = ContentPlan::factory()->create(['posting_date' => '2026-12-08']);
        $other = Brand::factory()->create();
        $pic = User::factory()->create(['role' => 'pic']);
        $folder = $other->driveFolders()->create(['name' => 'Tidak cocok', 'created_by' => $pic->id]);
        $this->actingAs($pic)->postJson(route('drive.packages.store', $plan->brand), ['caption' => 'Caption saja'])->assertUnprocessable()->assertJsonValidationErrors(['brand_id', 'planner_month', 'content_plan_id']);
        $this->postJson(route('drive.packages.store', $plan->brand), $this->selection($plan, ['planner_month' => '2026-11']))->assertUnprocessable()->assertJsonValidationErrors('content_plan_id');
        $this->postJson(route('drive.packages.store', $other), $this->selection($plan))->assertUnprocessable()->assertJsonValidationErrors(['brand_id', 'content_plan_id']);
        $this->postJson(route('drive.packages.store', $plan->brand), $this->selection($plan, ['folder_id' => $folder->id]))->assertUnprocessable()->assertJsonValidationErrors('folder_id');
        $this->assertDatabaseCount('drive_packages', 0);
    }

    public function test_planner_edits_sync_package_metadata_without_changing_caption_or_files(): void
    {
        Storage::fake('drive');
        $pic = User::factory()->create(['role' => 'pic']);
        $plan = ContentPlan::factory()->create(['type' => 'carousel']);
        $this->actingAs($pic)->post(route('drive.packages.store', $plan->brand), $this->selection($plan))->assertSessionHasNoErrors();
        $package = DrivePackage::firstOrFail();
        $file = $package->files()->create(['uploaded_by' => $pic->id, 'path' => 'uploads/sync-fixture', 'original_name' => 'final.png', 'mime_type' => 'image/png', 'kind' => 'asset', 'position' => 1, 'size' => 8]);
        Storage::disk('drive')->put($file->path, 'original');
        $package->update(['status' => 'ready', 'ready_by' => $pic->id, 'ready_at' => now()]);
        $plan->update(['headline' => 'Judul direvisi di planner', 'posting_date' => '2027-01-06', 'posting_time' => '20:15', 'platforms' => ['instagram' => false, 'tiktok' => true]]);
        $package->refresh();
        $this->assertSame('Judul direvisi di planner', $package->title);
        $this->assertSame('2027-01-06', $package->posting_date->format('Y-m-d'));
        $this->assertSame('20:15', $package->posting_time);
        $this->assertSame(['tiktok'], $package->platforms);
        $this->assertSame('ready', $package->status);
        $this->assertSame('Caption siap publish', $package->caption);
        $this->assertSame('original', Storage::disk('drive')->get($file->path));
        $plan->update(['type' => 'reels']);
        $this->assertSame('video', $package->fresh()->type);
        $this->assertSame('draft', $package->fresh()->status);
        $this->assertNull($package->fresh()->ready_at);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))
            ->delete(route('contents.destroy', $plan))->assertRedirect(route('contents.archive', $plan->brand));
        $this->assertSoftDeleted($plan);
        $this->assertSame($plan->id, $package->fresh()->content_plan_id);
        $this->assertSame('Judul direvisi di planner', $package->fresh()->title);
        Storage::disk('drive')->assertExists($file->path);
    }

    public function test_legacy_packages_can_link_to_planner_without_losing_existing_caption_or_assets(): void
    {
        $pic = User::factory()->create(['role' => 'pic']);
        $plan = ContentPlan::factory()->create(['type' => 'single']);
        $package = $plan->brand->drivePackages()->create(['created_by' => $pic->id, 'title' => 'Paket manual lama', 'type' => 'other', 'status' => 'draft', 'platforms' => ['facebook'], 'caption' => 'Caption lama']);
        $this->actingAs($pic)->put(route('drive.packages.update', $package), $this->selection($plan, ['caption' => 'Caption lama']))->assertSessionHasNoErrors();
        $this->assertSame($plan->headline, $package->fresh()->title);
        $this->assertSame($plan->id, $package->fresh()->content_plan_id);
        $this->assertSame('Caption lama', $package->fresh()->caption);
        $this->get($package->preparationUrl())->assertOk()->assertSee('data-drive-package=', false)->assertDontSee('name="title"', false)->assertDontSee('name="instructions"', false);
    }
}
