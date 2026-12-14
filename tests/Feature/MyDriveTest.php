<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\DriveFile;
use App\Models\DriveFolder;
use App\Models\DrivePackage;
use App\Models\User;
use App\Services\MediaCleanupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class MyDriveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('drive');
        Storage::fake('public');
    }

    private function payload(array $changes = []): array
    {
        return array_replace(['title' => 'Campaign Desember', 'type' => 'carousel', 'platforms' => ['instagram'], 'caption' => "Caption final\n#brand", 'instructions' => 'Upload sesuai urutan.'], $changes);
    }

    private function package(array $changes = []): DrivePackage
    {
        $pic = User::factory()->create(['role' => 'pic']);
        $brand = Brand::factory()->create();

        return $brand->drivePackages()->create([...$this->payload(), 'created_by' => $pic->id, 'status' => 'draft', ...$changes]);
    }

    private function plannerPayload(Brand $brand, array $changes = []): array
    {
        $plan = ContentPlan::factory()->for($brand)->create(['headline' => 'Revisi', 'type' => 'carousel', 'posting_date' => '2026-12-20']);

        return array_replace(['brand_id' => $brand->id, 'planner_month' => '2026-12', 'content_plan_id' => $plan->id, 'caption' => 'Caption final'], $changes);
    }

    private function file(DrivePackage $package, array $changes = [], string $bytes = 'original bytes'): DriveFile
    {
        $file = $package->files()->create(['uploaded_by' => $package->created_by, 'path' => 'uploads/'.$package->id.'/'.uniqid(), 'original_name' => 'slide.png', 'mime_type' => 'image/png', 'size' => strlen($bytes), 'kind' => 'asset', 'position' => $package->files()->count() + 1, ...$changes]);
        Storage::disk('drive')->put($file->path, $bytes);

        return $file;
    }

    public function test_brand_folders_follow_global_brands_and_rename_without_copying_data(): void
    {
        $brand = Brand::factory()->create(['name' => 'Brand Utama']);
        foreach (array_keys(User::ROLES) as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('brands.index', ['tab' => 'drive']))->assertOk()->assertSee('My Drive')->assertSee('Brand Utama');
            $response = $this->get(route('brands.index', ['tab' => 'drive', 'drive_brand' => $brand->id]))->assertOk();
            $response->assertDontSee('data-drive-new-package', false);
            $uploadResponse = $this->get(route('brands.index', ['tab' => 'upload', 'drive_brand' => $brand->id]))->assertOk();
            $user->canManageDrive() ? $uploadResponse->assertSee('data-drive-new-package', false) : $uploadResponse->assertDontSee('data-drive-new-package', false);
        }
        $brand->update(['name' => 'Nama Baru']);
        $this->get(route('brands.index', ['tab' => 'drive']))->assertSee('Nama Baru')->assertDontSee('Brand Utama');
        $this->assertDatabaseCount('drive_folders', 0);
    }

    public function test_only_pic_and_admin_can_create_folders_and_packages(): void
    {
        $brand = Brand::factory()->create();
        foreach (['copywriter', 'uploader'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->post(route('drive.packages.store', $brand), $this->payload())->assertForbidden();
            $this->post(route('drive.folders.store', $brand), ['name' => 'Campaign'])->assertForbidden();
        }
        foreach (['pic', 'super_admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->post(route('drive.folders.store', $brand), ['name' => $role])->assertSessionHasNoErrors();
            $this->post(route('drive.packages.store', $brand), $this->plannerPayload($brand))->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('drive_packages', 2);
        $this->assertDatabaseCount('drive_folders', 2);
    }

    public function test_folder_hierarchy_is_scoped_and_nonempty_folders_cannot_be_deleted(): void
    {
        $package = $this->package();
        $this->actingAs(User::find($package->created_by));
        $folder = $package->brand->driveFolders()->create(['created_by' => $package->created_by, 'name' => 'Desember']);
        $package->update(['folder_id' => $folder->id]);
        $other = Brand::factory()->create();
        $this->post(route('drive.folders.store', $other), ['name' => 'Cross brand', 'parent_id' => $folder->id])->assertSessionHasErrors('parent_id');
        $this->delete(route('drive.folders.destroy', $folder))->assertSessionHasErrors('drive');
        $this->assertModelExists($folder);
        $this->assertModelExists($package);
        $this->put(route('drive.folders.update', $folder), ['name' => 'Campaign Akhir Tahun'])->assertSessionHasNoErrors();
        $this->assertSame('Campaign Akhir Tahun', $folder->fresh()->name);
        $this->post(route('drive.folders.store', $package->brand), ['name' => 'Campaign Akhir Tahun'])->assertSessionHasErrors('name');
        $this->put(route('drive.folders.update', $folder), ['name' => 'Cycle', 'parent_id' => $folder->id])->assertSessionHasErrors('parent_id');
        for ($depth = 2; $depth <= 8; $depth++) {
            $this->post(route('drive.folders.store', $package->brand), ['name' => 'Level '.$depth, 'parent_id' => $folder->id])->assertSessionHasNoErrors();
            $folder = DriveFolder::latest('id')->first();
        }
        $this->post(route('drive.folders.store', $package->brand), ['name' => 'Level 9', 'parent_id' => $folder->id])->assertSessionHasErrors('drive');
        $this->assertDatabaseCount('drive_folders', 8);
        $this->delete(route('drive.folders.destroy', $folder))->assertSessionHasNoErrors();
        $this->assertModelMissing($folder);
    }

    public function test_package_metadata_and_planner_links_cannot_cross_brands(): void
    {
        $package = $this->package();
        $foreign = ContentPlan::factory()->create();
        $own = ContentPlan::factory()->for($package->brand)->create(['posting_date' => '2026-12-20']);
        $this->actingAs(User::find($package->created_by))->put(route('drive.packages.update', $package), $this->plannerPayload($package->brand, ['content_plan_id' => $foreign->id]))->assertSessionHasErrors('content_plan_id');
        $this->put(route('drive.packages.update', $package), $this->plannerPayload($package->brand, ['content_plan_id' => $own->id, 'caption' => 'Caption diperbarui']))->assertSessionHasNoErrors();
        $this->assertSame('Caption diperbarui', $package->fresh()->caption);
        $this->get($package->browserUrl())->assertOk()->assertSee('Caption diperbarui')->assertSee($own->headline);
        $this->get(route('brands.index', ['tab' => 'drive', 'drive_brand' => $foreign->brand_id, 'drive_package' => $package->id]))->assertNotFound();
    }

    public function test_original_files_are_private_and_thumbnail_replacement_removes_only_old_thumbnail(): void
    {
        $package = $this->package();
        $this->actingAs(User::find($package->created_by));
        $bytes = "original arbitrary publishing file\x00\xff";
        $upload = UploadedFile::fake()->createWithContent('material.psd', $bytes);
        $this->postJson(route('drive.files.store', $package), ['kind' => 'attachment', 'files' => [$upload]])->assertCreated();
        $asset = $package->files()->first();
        $this->assertSame($bytes, Storage::disk('drive')->get($asset->path));
        Storage::disk('public')->assertMissing($asset->path);
        $this->postJson(route('drive.files.store', $package), ['kind' => 'thumbnail', 'files' => [UploadedFile::fake()->image('cover.png')]])->assertCreated();
        $old = $package->files()->where('kind', 'thumbnail')->first();
        $this->postJson(route('drive.files.store', $package), ['kind' => 'thumbnail', 'files' => [UploadedFile::fake()->image('cover-new.png')]])->assertCreated();
        Storage::disk('drive')->assertExists($old->path);
        $this->assertDatabaseHas('media_deletions', ['object_key' => $old->path, 'attempts' => 0]);
        $this->artisan('media:cleanup')->assertSuccessful();
        Storage::disk('drive')->assertMissing($old->path);
        Storage::disk('drive')->assertExists($asset->path);
        $this->assertSame(1, $package->files()->where('kind', 'thumbnail')->count());
        $this->assertDatabaseCount('media_deletions', 0);
    }

    public function test_upload_limits_and_failed_writes_preserve_existing_files_and_rollback_new_files(): void
    {
        $package = $this->package();
        $existing = $this->file($package);
        $this->actingAs(User::find($package->created_by));
        $this->postJson(route('drive.files.store', $package), ['kind' => 'asset', 'files' => [UploadedFile::fake()->create('too-large.mp4', 524289)]])->assertUnprocessable();
        config(['drive.max_files' => 1]);
        $this->postJson(route('drive.files.store', $package), ['kind' => 'asset', 'files' => [UploadedFile::fake()->create('one.txt', 1)]])->assertUnprocessable();
        config(['drive.max_files' => 50, 'drive.package_max_bytes' => 20]);
        $this->postJson(route('drive.files.store', $package), ['kind' => 'asset', 'files' => [UploadedFile::fake()->createWithContent('size.txt', str_repeat('a', 30))]])->assertUnprocessable();
        config(['drive.package_max_bytes' => 2147483648]);
        DriveFile::creating(function ($file): void {
            if ($file->original_name === 'retry.txt') {
                throw new \RuntimeException('Metadata write unavailable');
            }
        });
        $this->postJson(route('drive.files.store', $package), ['kind' => 'asset', 'files' => [UploadedFile::fake()->create('retry.txt', 1)]])->assertStatus(503);
        $this->assertSame(1, $package->files()->count());
        Storage::disk('drive')->assertExists($existing->path);
        $this->assertSame([$existing->path], Storage::disk('drive')->allFiles('uploads'));
    }

    public function test_ready_requires_caption_and_complete_carousel_and_locks_mutations_until_draft(): void
    {
        $package = $this->package(['caption' => '']);
        $first = $this->file($package);
        $this->actingAs(User::find($package->created_by))->patch(route('drive.packages.state', $package), ['state' => 'ready'])->assertSessionHasErrors('drive');
        $package->update(['caption' => 'Siap unggah']);
        $this->patch(route('drive.packages.state', $package), ['state' => 'ready'])->assertSessionHasErrors('drive');
        $this->file($package);
        $this->patch(route('drive.packages.state', $package), ['state' => 'ready'])->assertSessionHasNoErrors();
        $this->assertSame('ready', $package->fresh()->status);
        $this->assertSame($package->created_by, $package->fresh()->ready_by);
        $this->putJson(route('drive.packages.update', $package), $this->plannerPayload($package->brand))->assertUnprocessable()->assertJsonValidationErrors('drive');
        $this->postJson(route('drive.files.store', $package), ['kind' => 'asset', 'files' => [UploadedFile::fake()->image('late.png')]])->assertUnprocessable();
        $this->delete(route('drive.files.destroy', $first))->assertSessionHasErrors('drive');
        $this->delete(route('drive.packages.destroy', $package))->assertSessionHasErrors('drive');
        $this->patch(route('drive.packages.state', $package), ['state' => 'draft'])->assertSessionHasNoErrors();
        $this->put(route('drive.packages.update', $package), $this->plannerPayload($package->brand))->assertSessionHasNoErrors();
        $this->assertSame('Revisi', $package->fresh()->title);
    }

    public function test_video_handoff_requires_thumbnail_and_existing_source_files(): void
    {
        $package = $this->package(['type' => 'video']);
        $video = $this->file($package, ['mime_type' => 'video/mp4', 'original_name' => 'video.mp4']);
        $this->actingAs(User::find($package->created_by))->patch(route('drive.packages.state', $package), ['state' => 'ready'])->assertSessionHasErrors('drive');
        $thumbnail = $this->file($package, ['kind' => 'thumbnail']);
        Storage::disk('drive')->delete($video->path);
        $this->patch(route('drive.packages.state', $package), ['state' => 'ready'])->assertSessionHasErrors('drive');
        Storage::disk('drive')->put($video->path, 'restored video');
        $this->patch(route('drive.packages.state', $package), ['state' => 'ready'])->assertSessionHasNoErrors();
        $this->get($package->browserUrl())->assertOk()->assertSee('poster="'.$thumbnail->previewUrl().'"', false)->assertSee('controls', false);
    }

    public function test_all_roles_preview_while_only_authorized_roles_download_at_handoff(): void
    {
        $package = $this->package();
        $file = $this->file($package);
        foreach (array_keys(User::ROLES) as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get($package->browserUrl())->assertOk()->assertSee('data-drive-copy', false);
            $this->get($file->previewUrl())->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $response = $this->get($file->downloadUrl());
            in_array($role, ['super_admin', 'pic'], true) ? $response->assertOk() : $response->assertForbidden();
        }
        $package->update(['status' => 'ready']);
        foreach (array_keys(User::ROLES) as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $response = $this->get($file->downloadUrl());
            $role === 'copywriter' ? $response->assertForbidden() : $response->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        }
        $uploader = User::factory()->create(['role' => 'uploader']);
        $this->actingAs($uploader)->patch(route('drive.packages.state', $package), ['state' => 'draft'])->assertForbidden();
        $this->post(route('drive.files.store', $package), [])->assertForbidden();
        $this->delete(route('drive.files.destroy', $file))->assertForbidden();
        $this->delete(route('drive.packages.destroy', $package))->assertForbidden();
        $this->patch(route('contents.toggle-made', ContentPlan::factory()->create()))->assertForbidden();
        $this->post(route('contents.store', $package->brand), [])->assertForbidden();
    }

    public function test_slide_order_notes_and_groups_save_and_foreign_file_ids_are_rejected(): void
    {
        $package = $this->package();
        $one = $this->file($package);
        $two = $this->file($package);
        $foreign = $this->file($this->package());
        $this->actingAs(User::find($package->created_by));
        $this->patch(route('drive.files.order', $package), ['items' => [['id' => $foreign->id, 'position' => 1, 'kind' => 'asset']]])->assertSessionHasErrors('items.0.id');
        $this->patch(route('drive.files.order', $package), ['items' => [['id' => $one->id, 'position' => 2, 'kind' => 'asset', 'label' => 'Slide 2', 'notes' => 'Tanpa crop'], ['id' => $two->id, 'position' => 1, 'kind' => 'asset', 'label' => 'Slide 1']]])->assertSessionHasNoErrors();
        $this->assertSame([$two->id, $one->id], $package->files()->pluck('id')->all());
        $this->assertSame('Tanpa crop', $one->fresh()->notes);
        $this->delete(route('drive.files.destroy', $two))->assertSessionHasNoErrors();
        $this->assertSame(1, $one->fresh()->position);
        $this->artisan('media:cleanup')->assertSuccessful();
        Storage::disk('drive')->assertMissing($two->path);
    }

    public function test_video_range_requests_and_safe_text_preview_do_not_execute_uploaded_markup(): void
    {
        $package = $this->package();
        $video = $this->file($package, ['mime_type' => 'video/mp4'], '0123456789');
        $html = $this->file($package, ['mime_type' => 'text/html', 'original_name' => 'index.html'], '<script>alert(1)</script>');
        $unknown = $this->file($package, ['mime_type' => 'application/octet-stream']);
        $this->actingAs(User::factory()->create(['role' => 'copywriter']))->withHeader('Range', 'bytes=2-5')->get($video->previewUrl())->assertStatus(206)->assertHeader('Content-Range', 'bytes 2-5/10');
        $this->flushHeaders();
        $this->get($html->previewUrl())->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($unknown->previewUrl())->assertStatus(415);
        Storage::disk('drive')->delete($video->path);
        $this->get($video->previewUrl())->assertNotFound();
    }

    public function test_zip_keeps_original_assets_with_caption_and_numbered_publish_instructions(): void
    {
        $package = $this->package(['status' => 'ready']);
        $first = $this->file($package, ['original_name' => '../../slide 1.png', 'label' => 'Pembuka', 'notes' => 'Slide pertama'], "PNG\x00original");
        $this->file($package, ['kind' => 'thumbnail', 'original_name' => 'cover.jpg'], 'cover original');
        $this->actingAs(User::factory()->create(['role' => 'uploader']));
        $response = $this->get(route('drive.packages.bundle', $package))->assertOk()->assertHeader('Content-Type', 'application/zip');
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertSame($package->caption, $zip->getFromName('caption.txt'));
        $this->assertStringContainsString('Slide pertama', $zip->getFromName('urutan-file.txt'));
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            $this->assertStringNotContainsString('../', $name);
            if (str_starts_with($name, 'konten/')) {
                $this->assertSame(Storage::disk('drive')->get($first->path), $zip->getFromIndex($i));
            }
        }
        $zip->close();
        unlink($path);
    }

    public function test_search_finds_files_and_captions_across_subfolders_and_filters_ready_state(): void
    {
        $package = $this->package(['caption' => 'UnikCaption77', 'status' => 'ready']);
        $folder = $package->brand->driveFolders()->create(['name' => 'Campaign', 'created_by' => $package->created_by]);
        $package->update(['folder_id' => $folder->id]);
        $this->file($package, ['original_name' => 'unik-file.mov']);
        $this->actingAs(User::factory()->create(['role' => 'uploader']));
        foreach (['UnikCaption77', 'unik-file.mov'] as $query) {
            $this->get(route('brands.index', ['tab' => 'drive', 'drive_brand' => $package->brand_id, 'drive_q' => $query]))->assertOk()->assertSee($package->title);
        }
        $this->get(route('brands.index', ['tab' => 'drive', 'drive_brand' => $package->brand_id, 'drive_q' => 'UnikCaption77', 'drive_status' => 'draft']))->assertOk()->assertDontSee($package->title);
    }

    public function test_brand_delete_cascades_nested_drive_and_private_cleanup_does_not_touch_other_brands(): void
    {
        $package = $this->package();
        $first = $this->file($package);
        $folder = $package->brand->driveFolders()->create(['name' => 'Bulan', 'created_by' => $package->created_by]);
        $child = $package->brand->driveFolders()->create(['name' => 'Campaign', 'parent_id' => $folder->id, 'created_by' => $package->created_by]);
        $package->update(['folder_id' => $child->id]);
        $other = $this->file($this->package());
        $this->actingAs(User::factory()->create())->delete(route('brands.destroy', $package->brand))->assertSessionHasNoErrors();
        $this->assertModelMissing($package);
        $this->assertModelMissing($folder);
        $this->assertModelMissing($child);
        $this->artisan('media:cleanup')->assertSuccessful();
        Storage::disk('drive')->assertMissing($first->path);
        Storage::disk('drive')->assertExists($other->path);
    }

    public function test_private_cleanup_queue_survives_transaction_and_can_be_retried(): void
    {
        $cleanup = app(MediaCleanupService::class);
        Storage::disk('drive')->put('uploads/obsolete', 'old');
        DB::transaction(fn () => $cleanup->queue(['uploads/obsolete'], 'drive'));
        $this->assertDatabaseHas('media_deletions', ['object_key' => 'uploads/obsolete', 'storage_disk' => 'drive']);
        $this->assertSame(0, $cleanup->flush());
        Storage::disk('drive')->assertMissing('uploads/obsolete');
    }

    public function test_admin_can_assign_uploader_role_and_inactive_users_have_no_drive_access(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(route('accounts.store'), ['name' => 'Uploader Baru', 'email' => 'upload@example.test', 'role' => 'uploader', 'is_active' => true, 'password' => 'UploadTest2026!', 'password_confirmation' => 'UploadTest2026!'])->assertSessionHasNoErrors();
        $account = User::where('email', 'upload@example.test')->firstOrFail();
        $this->assertSame('uploader', $account->role);
        $package = $this->package();
        $file = $this->file($package);
        $account->update(['is_active' => false]);
        $this->actingAs($account)->get($file->previewUrl())->assertRedirect(route('login'));
    }

    public function test_invalid_forms_keep_folder_context_and_render_malformed_input_safely(): void
    {
        $package = $this->package();
        $this->actingAs(User::find($package->created_by));
        $folder = $package->brand->driveFolders()->create(['name' => 'Desember', 'created_by' => $package->created_by]);
        $this->from($folder->browserUrl())->post(route('drive.folders.store', $package->brand), ['name' => ['invalid'], 'parent_id' => $folder->id])->assertRedirect($folder->browserUrl())->assertSessionHasInput('drive_action', 'folder')->assertSessionHasInput('form_kind', 'drive')->assertSessionHasErrors('name');
        // Preserve the session cookie across the redirect, as a browser does.
        $this->withCookie(config('session.cookie'), app('session.store')->getId())->get($folder->browserUrl())->assertOk()->assertSee('class="overlay open" id="drive-folder-modal"', false);
        $uploadFolderUrl = route('brands.index', ['tab' => 'upload', 'drive_brand' => $package->brand_id, 'drive_folder' => $folder->id]);
        $this->post(route('drive.packages.store', $package->brand), $this->plannerPayload($package->brand, ['content_plan_id' => ['invalid'], 'folder_id' => $folder->id]))->assertRedirect($uploadFolderUrl)->assertSessionHasInput('folder_id', $folder->id);
        $this->get($uploadFolderUrl)->assertOk()->assertSee('class="overlay open" id="drive-package-modal"', false);
    }
}
