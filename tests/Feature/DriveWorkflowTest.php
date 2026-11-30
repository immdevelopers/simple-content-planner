<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\DrivePackage;
use App\Models\User;
use App\Services\DriveReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DriveWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('drive');
        Storage::fake('public');
    }

    private function packet(Brand $brand, User $pic, string $status = 'draft', bool $uploaded = true): DrivePackage
    {
        $packet = $brand->drivePackages()->create(['created_by' => $pic->id, 'title' => 'Materi '.$brand->name, 'type' => 'single', 'status' => $status, 'platforms' => ['instagram'], 'caption' => 'Caption final']);
        if ($uploaded) {
            $path = 'qa-'.$packet->id.'.png';
            $packet->files()->create(['uploaded_by' => $pic->id, 'path' => $path, 'original_name' => 'slide.png', 'mime_type' => 'image/png', 'size' => 10, 'kind' => 'asset', 'position' => 1]);
            Storage::disk('drive')->put($path, 'original');
        }

        return $packet;
    }

    public function test_root_offers_one_preparation_entry_point_to_pic_and_admin_only(): void
    {
        Brand::factory()->create();
        foreach (array_keys(User::ROLES) as $role) {
            $user = User::factory()->create(['role' => $role]);
            $response = $this->actingAs($user)->get(route('brands.index', ['tab' => 'drive']))->assertOk()
                ->assertSee('HASIL UNGGAHAN TIM')->assertSee('Semua unggahan')->assertSee('Siap publish')->assertDontSee('data-drive-new-package', false);
            $response = $this->get(route('brands.index', ['tab' => 'upload']))->assertOk();
            if ($user->canManageDrive()) {
                $response->assertSee('data-drive-new-package', false)->assertSee('Pilih brand…')->assertSee('Lanjut ke file')
                    ->assertViewHas('drivePlannerOptions', fn ($options) => $options['plans']->isEmpty());
            } else {
                $response->assertDontSee('data-drive-new-package', false)->assertDontSee('data-drive-package-form', false);
            }
        }
    }

    public function test_ready_shelf_includes_nested_packages_from_all_brands_and_search_never_leaks_drafts(): void
    {
        $pic = User::factory()->create(['role' => 'pic']);
        $first = Brand::factory()->create(['name' => 'Kopi Utama']);
        $second = Brand::factory()->create(['name' => 'Studio Kedua']);
        $ready = $this->packet($first, $pic, 'ready');
        $folder = $second->driveFolders()->create(['name' => 'Campaign', 'created_by' => $pic->id]);
        $nested = $this->packet($second, $pic, 'ready');
        $nested->update(['folder_id' => $folder->id]);
        $draft = $this->packet($first, $pic);
        $this->actingAs(User::factory()->create(['role' => 'uploader']))
            ->get(route('brands.index', ['tab' => 'drive', 'drive_view' => 'ready']))->assertOk()
            ->assertViewHas('drivePackages', fn ($packages) => $packages->pluck('id')->sort()->values()->all() === [$ready->id, $nested->id]);
        foreach (['Kopi Utama', 'Caption final'] as $search) {
            $response = $this->get(route('brands.index', ['tab' => 'drive', 'drive_view' => 'ready', 'drive_q' => $search]))->assertOk();
            $response->assertViewHas('drivePackages', fn ($packages) => $packages->every(fn ($package) => $package->status === 'ready') && ! $packages->contains('id', $draft->id));
        }
        $this->get(route('brands.index', ['tab' => 'drive', 'drive_view' => 'ready', 'drive_q' => 'Studio Kedua']))->assertOk()
            ->assertViewHas('drivePackages', fn ($packages) => $packages->pluck('id')->all() === [$nested->id]);
        $this->get(route('brands.index', ['tab' => 'drive', 'drive_view' => 'draft']))->assertOk()
            ->assertViewHas('drivePackages', fn ($packages) => $packages->pluck('id')->all() === [$draft->id]);
        $this->get(route('drive.packages.bundle', $draft))->assertForbidden();
    }

    public function test_global_shelf_pagination_preserves_status_and_query_and_invalid_view_is_safe(): void
    {
        $pic = User::factory()->create(['role' => 'pic']);
        $brand = Brand::factory()->create(['name' => 'Banyak Konten']);
        for ($i = 0; $i < 13; $i++) {
            $this->packet($brand, $pic, 'ready');
        }
        $this->actingAs($pic)->get(route('brands.index', ['tab' => 'drive', 'drive_view' => 'ready', 'drive_q' => 'Banyak']))->assertOk()
            ->assertViewHas('drivePackages', fn ($packages) => $packages->count() === 12 && $packages->total() === 13 && str_contains($packages->nextPageUrl(), 'drive_view=ready') && str_contains($packages->nextPageUrl(), 'drive_q=Banyak'));
        $this->get(route('brands.index', ['tab' => 'drive', 'drive_view' => ['ready']]))->assertOk()
            ->assertViewHas('driveView', 'brands')->assertViewHas('drivePackages', null);
    }

    public function test_root_form_can_recover_selection_and_create_using_planner_without_manual_metadata(): void
    {
        $pic = User::factory()->create(['role' => 'pic']);
        $plan = ContentPlan::factory()->create(['headline' => 'Story peluncuran', 'type' => 'story', 'posting_date' => '2026-12-10']);
        $folder = $plan->brand->driveFolders()->create(['name' => 'Campaign', 'created_by' => $pic->id]);
        $values = ['form_kind' => 'drive', 'drive_action' => 'package', 'brand_id' => $plan->brand_id, 'planner_month' => '2026-12', 'content_plan_id' => $plan->id, 'caption' => "Caption\n#final", 'folder_id' => $folder->id];
        $this->actingAs($pic)->withSession(['_old_input' => $values])->get(route('brands.index', ['tab' => 'upload']))->assertOk()
            ->assertViewHas('driveFormBrand', fn ($brand) => $brand->id === $plan->brand_id)
            ->assertViewHas('drivePlannerOptions', fn ($options) => $options['month'] === '2026-12' && $options['folders']->first()['id'] === $folder->id);
        $this->post(route('drive.packages.store', $plan->brand), $values)->assertSessionHasNoErrors();
        $package = DrivePackage::sole();
        $this->assertSame($plan->headline, $package->title);
        $this->assertSame('story', $package->type);
        $this->assertSame($values['caption'], $package->caption);
        $this->assertSame($folder->id, $package->folder_id);
    }

    public function test_visible_readiness_and_server_guard_agree_on_caption_files_and_missing_storage(): void
    {
        $pic = User::factory()->create(['role' => 'pic']);
        $package = $this->packet(Brand::factory()->create(), $pic, 'draft', false);
        $package->update(['caption' => '']);
        $this->actingAs($pic)->get($package->preparationUrl())->assertOk()->assertSee('Isi caption')->assertSee('Kelengkapan konten')->assertSee('File utama ditambahkan');
        $this->patch(route('drive.packages.state', $package), ['state' => 'ready'])->assertSessionHasErrors('drive');
        $package->files()->create(['uploaded_by' => $pic->id, 'path' => 'slide.png', 'original_name' => 'slide.png', 'mime_type' => 'image/png', 'size' => 10, 'kind' => 'asset', 'position' => 1]);
        $package->update(['caption' => 'Caption lengkap']);
        $checks = app(DriveReadiness::class)->checks($package->fresh());
        $this->assertTrue($checks['caption']['met']);
        $this->assertFalse($checks['storage']['met']);
        $this->patch(route('drive.packages.state', $package), ['state' => 'ready'])->assertSessionHasErrors('drive');
        Storage::disk('drive')->put('slide.png', 'original');
        $this->get($package->preparationUrl())->assertOk()->assertSee('Semua lengkap.');
        $this->patch(route('drive.packages.state', $package), ['state' => 'ready'])->assertSessionHasNoErrors();
        $this->assertSame('ready', $package->fresh()->status);
    }

    public function test_upload_tab_contains_empty_drafts_while_drive_only_lists_uploaded_results(): void
    {
        $pic = User::factory()->create(['role' => 'pic']);
        $brand = Brand::factory()->create();
        $empty = $this->packet($brand, $pic, 'draft', false);
        $uploaded = $this->packet($brand, $pic);
        $this->actingAs($pic)->get(route('brands.index', ['tab' => 'upload']))->assertOk()
            ->assertViewHas('uploadPackages', fn ($packages) => $packages->contains('id', $empty->id) && $packages->contains('id', $uploaded->id))
            ->assertSeeInOrder(['Kalender', 'Upload Konten', 'My Drive']);
        $this->get(route('brands.index', ['tab' => 'drive', 'drive_view' => 'all']))->assertOk()
            ->assertViewHas('drivePackages', fn ($packages) => $packages->pluck('id')->all() === [$uploaded->id])
            ->assertDontSee('data-drive-new-package', false)->assertDontSee('data-drive-package-form', false);
        $plan = ContentPlan::factory()->for($brand)->create(['posting_date' => '2026-12-01']);
        $response = $this->post(route('drive.packages.store', $brand), ['brand_id' => $brand->id, 'content_plan_id' => $plan->id, 'planner_month' => '2026-12']);
        $response->assertRedirect(DrivePackage::latest('id')->first()->preparationUrl());
    }

    public function test_every_role_gets_a_simple_inline_reader_with_schedule_and_caption_and_no_upload_form(): void
    {
        $pic = User::factory()->create(['role' => 'pic']);
        $packet = $this->packet(Brand::factory()->create(), $pic, 'ready');
        $packet->update(['posting_date' => '2026-12-10', 'posting_time' => '18:30']);
        foreach (array_keys(User::ROLES) as $role) {
            $user = User::factory()->create(['role' => $role]);
            $response = $this->actingAs($user)->get($packet->browserUrl())->assertOk()
                ->assertSee('data-drive-inline-gallery', false)->assertSee('data-drive-inline-stage', false)
                ->assertSee('Jadwal publish')->assertSee('18:30 WIB')->assertSee('Caption final')->assertSee('Salin caption')
                ->assertDontSee('data-drive-upload', false)->assertDontSee('Kelengkapan konten')->assertDontSee('drive-order-editor', false);
            $user->can('download', $packet) ? $response->assertSee('Unduh paket ZIP') : $response->assertDontSee('Unduh paket ZIP');
            $user->canManageDrive() ? $response->assertSee($packet->preparationUrl()) : $response->assertDontSee('Kelola di Upload Konten');
        }
    }

    public function test_text_and_svg_attachments_have_sandboxed_inline_preview_served_as_plain_text(): void
    {
        $pic = User::factory()->create(['role' => 'pic']);
        $packet = $this->packet(Brand::factory()->create(), $pic, 'draft', false);
        $this->actingAs($pic);
        foreach (['text/plain' => 'notes.txt', 'image/svg+xml' => 'art.svg'] as $mime => $name) {
            $file = $packet->files()->create(['uploaded_by' => $pic->id, 'path' => $name, 'original_name' => $name, 'mime_type' => $mime, 'size' => 32, 'kind' => 'attachment', 'position' => 1]);
            Storage::disk('drive')->put($name, '<script>parent.alert("unsafe")</script>');
            $this->get($packet->browserUrl())->assertOk()
                ->assertSee('<iframe src="'.$file->previewUrl().'" title="'.$name.'" sandbox></iframe>', false)
                ->assertDontSee('<script>parent.alert', false);
            $this->get($file->previewUrl())->assertOk()
                ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $file->delete();
        }
    }
}
