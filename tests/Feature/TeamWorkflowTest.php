<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use App\Services\DrivePlannerSelection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TeamWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $writer;

    private User $producer;

    private User $uploader;

    private Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();
        config(['team.enabled' => true]);
        Storage::fake('drive');
        Storage::fake('public');
        $this->admin = User::factory()->create(['role' => 'super_admin', 'name' => 'iboy']);
        $this->writer = User::factory()->create(['role' => 'copywriter', 'name' => 'wahyu dwi as']);
        $this->producer = User::factory()->create(['role' => 'pic', 'name' => 'hendra bachtiar']);
        $this->uploader = User::factory()->create(['role' => 'uploader', 'name' => 'septian fx']);
        $this->brand = Brand::factory()->for($this->admin)->create();
    }

    public function test_four_roles_handoff_revise_and_publish_the_same_content(): void
    {
        $this->actingAs($this->admin)->patch(route('team.default-uploader', $this->brand), ['default_uploader_id' => $this->uploader->id])->assertRedirect();
        $plan = $this->draft();
        $this->get(route('brands.index', ['tab' => 'drive']))->assertForbidden();
        $this->get(route('brands.index', ['tab' => 'upload']))->assertForbidden();
        $this->get(route('brands.index', ['tab' => 'space']))->assertOk()->assertSee($plan->headline);
        $this->get(route('brands.workspace', $this->brand))->assertOk()
            ->assertSee('aria-current="location"', false)->assertSee('My Space')
            ->assertDontSee('Upload Konten')->assertDontSee('My Drive');
        $this->get($plan->teamUrl())->assertOk()->assertSee('Kirim ke produksi');
        $this->change($plan, 'send', ['producer_id' => $this->producer->id])->assertSessionHasErrors('workflow');
        $this->change($plan, 'send', ['producer_id' => $this->producer->id, 'confirmed' => 1])->assertRedirect($plan->teamUrl());
        $this->assertSame(1, $plan->teamWorkflow()->first()->brief_revision);
        $this->put(route('contents.update', $plan), $this->brief(['headline' => 'Perubahan tanpa serah terima']))->assertForbidden();

        $this->actingAs($this->producer);
        $this->get(route('brands.index', ['tab' => 'upload']))
            ->assertOk()->assertSee('Antrean produksi')->assertSee('Buka brief')
            ->assertViewHas('uploadQueue', fn ($queue) => $queue->total() === 1 && $queue->first()->content_plan_id === $plan->id);
        $this->get(route('team.notices'))->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('items.0.headline', $plan->headline);
        $this->get(route('brands.index', ['tab' => 'drive']))->assertForbidden();
        $this->get(route('brands.workspace', $this->brand))->assertForbidden();
        $this->get(route('contents.pdf.download', $plan))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($plan->teamUrl())->assertOk()->assertSee('Mulai produksi');
        $this->change($plan, 'brief_revision', ['reason' => 'Perjelas target audiens.'])->assertRedirect();
        $this->get(route('contents.preview', $plan))->assertForbidden();

        $this->actingAs($this->writer)->get($plan->teamUrl())->assertOk()->assertSee('Perjelas target audiens.');
        $this->change($plan, 'send', ['producer_id' => $this->producer->id, 'confirmed' => 1])->assertRedirect();
        $this->assertSame(2, $plan->teamWorkflow()->first()->brief_revision);
        $this->actingAs($this->producer);
        $version = $plan->teamWorkflow()->value('version');
        $this->change($plan, 'start')->assertRedirect();
        $this->change($plan, 'start', ['version' => $version])->assertSessionHasErrors('workflow');
        $this->change($plan, 'package')->assertRedirect();
        $package = $plan->teamWorkflow()->first()->package;
        $this->get($package->preparationUrl())->assertOk()->assertSee('Caption final');
        $this->change($plan, 'package')->assertRedirect($package->preparationUrl());
        $this->assertSame(1, $plan->drivePackages()->count());
        $this->patch(route('drive.packages.state', $package), ['state' => 'ready'])->assertForbidden();

        $this->actingAs($this->uploader)->get($package->browserUrl())->assertForbidden();
        $this->get(route('brands.index', ['tab' => 'drive']))
            ->assertOk()->assertViewHas('driveView', 'mine')
            ->assertViewHas('drivePackages', fn ($packages) => $packages->total() === 0);
        $this->get(route('contents.detail', $plan))->assertOk()->assertSee($plan->headline)->assertDontSee('Rahasia konsep');
        $this->get(route('contents.pdf.download', $plan))->assertForbidden();
        $this->change($plan, 'publish', ['confirmed' => 1, 'platform' => 'instagram'])->assertSessionHasErrors('workflow');

        $this->actingAs($this->producer);
        $this->change($plan, 'produced', ['confirmed' => 1])->assertRedirect();
        $this->change($plan, 'handoff')->assertSessionHasErrors('workflow');
        $this->put(route('drive.packages.update', $package), [
            'brand_id' => $this->brand->id, 'content_plan_id' => $plan->id, 'planner_month' => $plan->posting_date->format('Y-m'), 'caption' => "Caption final\n#Tim",
        ])->assertRedirect($package->preparationUrl());
        $this->postJson(route('drive.files.store', $package), ['kind' => 'asset', 'files' => [UploadedFile::fake()->image('story.png')]])->assertCreated();
        $file = $package->files()->firstOrFail();
        $this->get($file->previewUrl())->assertOk();
        $this->get($file->downloadUrl())->assertForbidden();
        $this->change($plan, 'handoff')->assertRedirect();
        $this->assertSame('ready', $package->fresh()->status);
        $this->get($package->preparationUrl())->assertForbidden();
        $this->archiveAndRestore($plan, []);

        $this->actingAs($this->uploader);
        $notice = DB::table('team_notices')->where('user_id', $this->uploader->id)->orderByDesc('id')->value('id');
        $this->post(route('team.notices.open', $notice))->assertRedirect($package->browserUrl());
        $this->get(route('brands.index', ['tab' => 'drive']))
            ->assertOk()->assertViewHas('drivePackages', fn ($packages) => $packages->total() === 1 && $packages->first()->id === $package->id);
        $this->get($package->browserUrl())->assertOk()->assertSee('Konfirmasi tayang')->assertSee('Caption final');
        $this->get($file->previewUrl())->assertOk();
        $this->get($file->downloadUrl())->assertOk();
        $this->get(route('drive.packages.bundle', $package))->assertOk();
        $this->change($plan, 'asset_revision', ['reason' => 'Perbaiki cover.'])->assertRedirect();
        $this->get($file->downloadUrl())->assertForbidden();
        $this->actingAs($this->producer);
        $this->get($package->preparationUrl())->assertOk()->assertSee('Serahkan ke Uploader');
        $this->change($plan, 'handoff')->assertRedirect();

        $this->actingAs($this->uploader);
        $this->change($plan, 'publish', ['confirmed' => 1, 'platform' => 'instagram', 'published_url' => 'https://example.test/story'])->assertRedirect($package->browserUrl());
        $this->assertSame('ready', $plan->teamWorkflow()->value('stage'));
        $this->archiveAndRestore($plan, ['instagram']);
        $this->actingAs($this->uploader);
        $this->change($plan, 'asset_revision', ['reason' => 'Terlambat untuk revisi.'])->assertSessionHasErrors('workflow');
        $this->change($plan, 'publish', ['confirmed' => 1, 'platform' => 'tiktok'])->assertRedirect();
        $this->assertSame('published', $plan->teamWorkflow()->value('stage'));
        $this->archiveAndRestore($plan, ['instagram', 'tiktok']);
        $this->actingAs($this->uploader);
        $this->get(route('brands.index', ['tab' => 'drive']))
            ->assertOk()->assertViewHas('drivePackages', fn ($packages) => $packages->total() === 0);
        $this->get(route('brands.index', ['tab' => 'drive', 'drive_view' => 'published']))
            ->assertOk()->assertViewHas('drivePackages', fn ($packages) => $packages->total() === 1 && $packages->first()->id === $package->id);
        $this->get(route('brands.index', ['tab' => 'calendar']))->assertOk()->assertSee('Sudah tayang');
        $this->actingAs($this->admin)->get($plan->teamUrl())->assertOk()->assertSee('Riwayat aktivitas');
        $this->change($plan, 'correct_publication', ['platform' => 'tiktok', 'reason' => 'Konfirmasi terlalu dini.'])->assertRedirect();
        $this->assertSame(['instagram'], array_keys($plan->teamWorkflow()->first()->publications));
        $this->assertDatabaseHas('team_workflow_events', ['action' => 'correct_publication', 'actor_id' => $this->admin->id]);
    }

    private function archiveAndRestore(ContentPlan $plan, array $platforms): void
    {
        $work = $plan->teamWorkflow()->with('package.files')->firstOrFail();
        $path = $work->package->files->first()->path;
        $events = DB::table('team_workflow_events')->where('team_workflow_id', $work->id)->count();
        $this->actingAs($this->admin)->delete(route('contents.destroy', $plan))->assertRedirect(route('contents.archive', $plan->brand));
        $this->assertSoftDeleted($plan);
        $this->get(route('contents.archive', $this->brand))->assertOk()->assertSee($plan->headline);
        $this->get($plan->teamUrl())->assertOk()->assertSee('Riwayat aktivitas');
        $this->delete(route('brands.destroy', $plan->brand))->assertSessionHasErrors('brand');
        $this->actingAs($this->uploader)->get($work->package->browserUrl())->assertOk()->assertDontSee('Konfirmasi tayang');
        $this->change($plan, 'publish', ['platform' => 'tiktok', 'confirmed' => 1])->assertNotFound();
        $this->get(route('drive.packages.bundle', $work->package))->assertOk();
        $this->patch(route('contents.restore', $plan))->assertForbidden();
        $this->actingAs($this->admin)->patch(route('contents.restore', $plan))->assertRedirect();
        $this->assertNotSoftDeleted($plan);
        $this->assertSame($work->publications, $work->fresh()->publications);
        $this->assertEqualsCanonicalizing($platforms, array_keys($work->fresh()->publications ?? []));
        $this->assertSame($work->stage, $work->fresh()->stage);
        $this->assertSame($work->package_id, $work->fresh()->package_id);
        $this->assertSame($events + 2, DB::table('team_workflow_events')->where('team_workflow_id', $work->id)->count());
        Storage::disk('drive')->assertExists($path);
    }

    public function test_legacy_multiple_packages_block_send_and_admin_can_recover_an_existing_production(): void
    {
        $plan = $this->draft();
        $data = ['created_by' => $this->admin->id, 'title' => 'Materi lama', 'type' => 'single', 'platforms' => ['instagram'], 'status' => 'draft'];
        $chosen = $this->brand->drivePackages()->create($data + ['content_plan_id' => $plan->id]);
        $this->brand->drivePackages()->create($data + ['content_plan_id' => $plan->id]);
        $selection = ['producer_id' => $this->producer->id, 'uploader_id' => $this->uploader->id, 'confirmed' => 1];
        $this->get($plan->teamUrl())->assertSee('Minta Super Admin memilih paket');
        $this->change($plan, 'send', $selection)->assertSessionHasErrors('workflow');
        $this->assertNull($plan->teamWorkflow()->value('package_id'));
        $plan->teamWorkflow()->update(['stage' => 'production', 'producer_id' => $this->producer->id, 'uploader_id' => $this->uploader->id]);
        $this->actingAs($this->producer);
        $this->change($plan, 'assign', ['package_id' => $chosen->id])->assertForbidden();
        $this->actingAs($this->admin);
        $this->change($plan, 'assign', ['package_id' => $chosen->id])->assertSessionHasNoErrors();
        $this->assertSame('production', $plan->teamWorkflow()->value('stage'));
        $this->assertSame($chosen->id, $plan->teamWorkflow()->value('package_id'));
        $this->assertSame(2, $plan->drivePackages()->count());
    }

    public function test_ready_legacy_package_must_be_valid_and_cannot_skip_unfinished_production(): void
    {
        $plan = $this->draft();
        $plan->update(['type' => 'single']);
        $data = ['created_by' => $this->admin->id, 'content_plan_id' => $plan->id, 'title' => 'Legacy single',
            'type' => 'single', 'platforms' => ['instagram'], 'status' => 'ready', 'caption' => 'Caption lama'];
        $package = $this->brand->drivePackages()->create($data);
        $foreign = Brand::factory()->create()->drivePackages()->create($data);
        $this->actingAs($this->admin);
        $this->change($plan, 'assign', ['package_id' => $foreign->id, 'uploader_id' => $this->uploader->id])->assertSessionHasErrors('workflow');
        foreach ([1, 2] as $position) {
            $path = "fixture/legacy-$position.png";
            Storage::disk('drive')->put($path, 'synthetic');
            $package->files()->create([
                'uploaded_by' => $this->admin->id, 'path' => $path, 'kind' => 'asset', 'position' => $position, 'size' => 9,
                'mime_type' => 'image/png', 'original_name' => "asset-$position.png",
            ]);
        }
        $selection = ['package_id' => $package->id, 'uploader_id' => $this->uploader->id];
        $this->change($plan, 'assign', $selection)->assertSessionHasErrors('workflow');
        $package->files()->where('position', 2)->delete();
        Storage::disk('drive')->delete('fixture/legacy-1.png');
        $this->change($plan, 'assign', $selection)->assertSessionHasErrors('workflow');
        $this->assertNull($plan->teamWorkflow()->value('package_id'));
        Storage::disk('drive')->put('fixture/legacy-1.png', 'synthetic');
        $this->change($plan, 'assign', $selection)->assertRedirect();
        $this->assertSame('brief', $plan->teamWorkflow()->value('stage'));
        $this->assertSame($package->id, $plan->teamWorkflow()->value('package_id'));
        $this->assertSame('draft', $package->fresh()->status);
        $this->assertSame('Caption lama', $package->fresh()->caption);
        $this->assertSame(1, $package->files()->count());
    }

    public function test_schedule_updates_automatic_deadlines_and_preserves_confirmed_manual_deadlines(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 10:00', 'Asia/Jakarta'));
        $plan = $this->draft();
        $this->put(route('contents.update', $plan), $this->brief(['posting_date' => '2026-12-20', 'workflow_version' => 1]))->assertSessionHasNoErrors();
        $this->change($plan, 'send', ['producer_id' => $this->producer->id, 'uploader_id' => $this->uploader->id, 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->admin);
        $this->change($plan, 'schedule', ['posting_date' => '2026-12-25', 'posting_time' => '18:30'])->assertSessionHasNoErrors();
        $work = $plan->teamWorkflow()->first();
        $this->assertSame('2026-12-23 18:30', $work->brief_due_at->timezone('Asia/Jakarta')->format('Y-m-d H:i'));
        $this->assertSame('2026-12-24 18:30', $work->production_due_at->timezone('Asia/Jakarta')->format('Y-m-d H:i'));
        $this->change($plan, 'assign', ['production_due_at' => '2026-12-22T00:10'])->assertSessionHasNoErrors();
        $earlier = ['posting_date' => '2026-12-21', 'posting_time' => '23:50'];
        $this->change($plan, 'schedule', $earlier)->assertSessionHasErrors('workflow');
        $this->change($plan, 'schedule', $earlier + ['confirm_manual_deadlines' => 1])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-22 00:10', $work->fresh()->production_due_at->timezone('Asia/Jakarta')->format('Y-m-d H:i'));
        $this->assertSame('2026-12-19 23:50', $work->fresh()->brief_due_at->timezone('Asia/Jakarta')->format('Y-m-d H:i'));
    }

    public function test_handoff_requires_the_exact_reviewed_material_revision_for_each_edit(): void
    {
        $plan = $this->draft();
        $plan->teamWorkflow()->update(['stage' => 'materials', 'producer_id' => $this->producer->id, 'uploader_id' => $this->uploader->id]);
        $package = $this->brand->drivePackages()->create([
            'content_plan_id' => $plan->id, 'created_by' => $this->producer->id,
            ...DrivePlannerSelection::metadata($plan),
            'status' => 'draft', 'caption' => 'Caption awal',
        ]);
        $plan->teamWorkflow()->update(['package_id' => $package->id]);
        $this->actingAs($this->producer);
        $this->postJson(route('drive.files.store', $package), ['kind' => 'asset', 'files' => [UploadedFile::fake()->image('main.png')]])->assertCreated();
        $asset = $package->files()->sole();
        $mutations = [
            fn () => $this->put(route('drive.packages.update', $package), [
                'brand_id' => $this->brand->id, 'content_plan_id' => $plan->id,
                'planner_month' => $plan->posting_date->format('Y-m'), 'caption' => 'Caption ditinjau',
            ])->assertRedirect(),
            fn () => $this->postJson(route('drive.files.store', $package), ['kind' => 'attachment', 'files' => [UploadedFile::fake()->image('extra.png')]])->assertCreated(),
            fn () => $this->patch(route('drive.files.order', $package), ['items' => [[
                'id' => $asset->id, 'kind' => 'asset', 'position' => 1, 'notes' => 'Arahan baru dan judul slide', 'label' => 'Slide utama',
            ]]])->assertRedirect(),
            fn () => $this->postJson(route('drive.files.store', $package), ['kind' => 'thumbnail', 'files' => [UploadedFile::fake()->image('thumb.png')]])->assertCreated(),
            fn () => $this->delete(route('drive.files.destroy', $package->files()->where('kind', 'attachment')->firstOrFail()))->assertRedirect(),
        ];
        $events = DB::table('team_workflow_events')->count();
        $version = $plan->teamWorkflow()->value('version');
        $this->change($plan, 'handoff', ['material_revision' => null])->assertSessionHasErrors('workflow');
        foreach ($mutations as $mutate) {
            $atReview = $package->fresh()->material_revision;
            $mutate();
            $this->assertSame($atReview + 1, $package->fresh()->material_revision);
            $this->change($plan, 'handoff', ['material_revision' => $atReview])->assertSessionHasErrors('workflow');
            $this->assertSame('draft', $package->fresh()->status);
            $this->assertSame($version, $plan->teamWorkflow()->value('version'));
            $this->assertSame($events, DB::table('team_workflow_events')->count());
            $this->assertDatabaseMissing('team_notices', ['user_id' => $this->uploader->id, 'message' => 'Materi siap tayang']);
        }
        $this->change($plan, 'handoff')->assertRedirect();
        $this->assertSame('ready', $package->fresh()->status);
        $this->assertSame('Caption ditinjau', $package->fresh()->caption);
        $this->assertSame(1, DB::table('team_notices')->where('message', 'Materi siap tayang')->count());
    }

    public function test_assignment_and_notice_scope_do_not_leak_other_users_tasks(): void
    {
        $plan = $this->draft();
        $this->change($plan, 'send', ['producer_id' => $this->producer->id, 'uploader_id' => $this->uploader->id, 'confirmed' => 1])->assertRedirect();
        $other = User::factory()->create(['role' => 'pic']);
        $notice = DB::table('team_notices')->where('user_id', $this->producer->id)->value('id');
        $this->actingAs($other)->get(route('contents.preview', $plan))->assertForbidden();
        $this->get(route('brands.index', ['tab' => 'space', 'person' => $this->producer->id]))->assertOk()->assertDontSee('Buka brief');
        $this->post(route('team.notices.open', $notice))->assertNotFound();
        $this->get(route('team.notices'))->assertJsonPath('unread', 0);
        $this->change($plan, 'start')->assertForbidden();
        $this->actingAs($this->producer)->post(route('team.notices.open', $notice))->assertRedirect($plan->teamUrl());
        $this->get(route('team.notices'))->assertJsonPath('unread', 0);
        $this->actingAs($this->admin)->get(route('brands.index', ['tab' => 'space', 'person' => $this->producer->id]))->assertOk()->assertSee('Buka brief');
        $this->change($plan, 'assign', ['producer_id' => $other->id])->assertRedirect();
        $this->actingAs($this->producer)->get(route('contents.preview', $plan))->assertForbidden();
        $this->actingAs($other)->get(route('contents.preview', $plan))->assertOk();

        $plan->teamWorkflow()->update(['production_due_at' => now()->addHours(2)]);
        $this->artisan('team:remind')->assertSuccessful();
        $this->artisan('team:remind')->assertSuccessful();
        $this->assertSame(1, DB::table('team_notices')->where('user_id', $other->id)->where('source_key', 'like', '%:due:%')->count());
    }

    public function test_legacy_packages_remain_readable_without_inventing_publication(): void
    {
        $legacy = ContentPlan::factory()->for($this->brand)->create(['is_made' => true, 'detail_html' => 'Isi produksi lama']);
        $package = $this->brand->drivePackages()->create([
            'content_plan_id' => $legacy->id, 'created_by' => $this->admin->id, 'title' => 'Materi lama', 'status' => 'ready',
            'type' => 'story', 'platforms' => ['instagram'], 'caption' => 'Caption lama',
        ]);
        $this->actingAs($this->uploader)->get($package->browserUrl())->assertOk()->assertSee('Caption lama')->assertDontSee('Konfirmasi tayang');
        $this->actingAs($this->admin)->get(route('brands.index', ['tab' => 'space', 'tasks' => 'review']))->assertOk()->assertSee($legacy->headline);
        $this->get($legacy->teamUrl())->assertOk()->assertSee('Perlu ditinjau');
        $this->change($legacy, 'assign', ['writer_id' => $this->writer->id])->assertRedirect();
        $this->assertSame('brief', $legacy->teamWorkflow()->value('stage'));
        $this->assertSame('ready', $package->fresh()->status);
        $this->assertNull($legacy->teamWorkflow()->first()->publications);
    }

    public function test_stale_brief_cannot_overwrite_newer_edit_and_unassigned_tasks_are_visible_to_admin(): void
    {
        $plan = $this->draft();
        $version = $plan->teamWorkflow()->value('version');
        $this->put(route('contents.update', $plan), $this->brief(['workflow_version' => $version, 'headline' => 'Judul revisi terbaru']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->put(route('contents.update', $plan), $this->brief(['workflow_version' => $version, 'headline' => 'Judul dari tab lama']))
            ->assertSessionHasErrors('workflow');
        $this->assertSame('Judul revisi terbaru', $plan->fresh()->headline);
        $this->assertSame($version + 1, $plan->teamWorkflow()->value('version'));

        $this->writer->update(['is_active' => false]);
        $this->actingAs($this->admin)->get(route('brands.index', ['tab' => 'space', 'tasks' => 'review']))->assertOk()
            ->assertSee('Judul revisi terbaru')->assertSee('Periksa penanggung jawab aktif');
    }

    public function test_task_search_keeps_personnel_scope_and_admin_queue_opens_the_correct_person(): void
    {
        $mine = $this->draft();
        $otherWriter = User::factory()->create(['role' => 'copywriter', 'name' => 'Writer lain']);
        $otherPlan = ContentPlan::factory()->for($this->brand)->create(['headline' => 'Story jadwal milik Writer lain']);
        $otherPlan->teamWorkflow()->create(['writer_id' => $otherWriter->id]);

        $this->get(route('brands.index', ['tab' => 'space', 'person' => $otherWriter->id, 'task_q' => 'Story jadwal']))
            ->assertOk()->assertSee($mine->teamUrl())->assertDontSee($otherPlan->teamUrl());

        $this->actingAs($this->admin)->get(route('brands.index', ['tab' => 'overview']))
            ->assertOk()->assertSee('Antrean tim')->assertSee(route('brands.index', ['tab' => 'space', 'person' => $otherWriter->id]));

        $this->get(route('brands.index', ['tab' => 'space', 'person' => $otherWriter->id, 'task_q' => $this->brand->name]))
            ->assertOk()->assertSee($otherPlan->teamUrl())->assertDontSee($mine->teamUrl());
    }

    public function test_daily_space_prioritizes_personal_work_by_jakarta_deadline(): void
    {
        $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Jakarta'));
        $other = User::factory()->create(['role' => 'pic']);
        $scheduledTask = function (string $title, ?string $due, User $owner, array $fields = []): ContentPlan {
            $plan = ContentPlan::factory()->for($this->brand)->create(array_replace([
                'headline' => $title, 'posting_date' => '2026-12-05', 'posting_time' => null,
            ], $fields));
            $plan->teamWorkflow()->create([
                'stage' => 'queued', 'producer_id' => $owner->id,
                'production_due_at' => $due ? Carbon::parse($due, 'Asia/Jakarta')->setTimezone(config('app.timezone')) : null,
            ]);

            return $plan;
        };
        $today = $scheduledTask('Tenggat siang ini', '2026-12-05 12:00', $this->producer);
        $late = $scheduledTask('Tenggat pagi terlewat', '2026-12-05 08:00', $this->producer);
        $unslotted = $scheduledTask('Tayang hari ini tanpa jam', null, $this->producer);
        $tomorrow = $scheduledTask('Tenggat lewat tengah malam', '2026-12-06 00:10', $this->producer);
        $lastDay = $scheduledTask('Tenggat akhir pekan depan', '2026-12-12 23:59', $this->producer);
        $scheduledTask('Tenggat di luar rentang reminder', '2026-12-13 00:00', $this->producer);
        $private = $scheduledTask('Tugas harian anggota lain', '2026-12-05 10:00', $other);

        $space = route('brands.index', ['tab' => 'space']);
        $this->actingAs($this->producer)->get($space.'&person='.$other->id)
            ->assertOk()
            ->assertSeeInOrder(['Tugas hari ini', 'Kerjakan dulu', $unslotted->headline, $late->headline, $today->headline, 'Reminder tenggat', $tomorrow->headline])
            ->assertSee('Tenggat · 23:59')
            ->assertDontSee($private->teamUrl())
            ->assertViewHas('teamDaily', fn ($daily) => $daily['late_count'] === 2
                && $daily['today']->pluck('task.content_plan_id')->all() === [$unslotted->id, $late->id, $today->id]
                && $daily['upcoming']->pluck('task.content_plan_id')->all() === [$tomorrow->id, $lastDay->id]);

        $this->actingAs($this->admin)->get($space.'&person='.$other->id)
            ->assertOk()->assertSee($private->teamUrl())->assertDontSee($late->teamUrl());
    }

    public function test_focus_inbox_and_reminder_use_the_same_automatic_brief_deadline(): void
    {
        $this->travelTo(Carbon::parse('2026-12-18 00:15', 'Asia/Jakarta'));
        $later = ContentPlan::factory()->for($this->brand)->create([
            'headline' => 'Manual jatuh tempo tanggal 19', 'posting_date' => '2026-12-20', 'posting_time' => '00:10',
        ]);
        $later->teamWorkflow()->create(['writer_id' => $this->writer->id, 'brief_due_at' => '2026-12-19 00:10:00']);
        $first = ContentPlan::factory()->for($this->brand)->create([
            'headline' => 'Otomatis jatuh tempo tanggal 18', 'posting_date' => '2026-12-20', 'posting_time' => '00:10',
        ]);
        $first->teamWorkflow()->create(['writer_id' => $this->writer->id]);
        $this->actingAs($this->writer)->get(route('brands.index', ['tab' => 'overview']))
            ->assertOk()->assertViewHas('teamFocus', fn ($task) => $task->content_plan_id === $first->id);
        $this->get(route('brands.index', ['tab' => 'space']))
            ->assertOk()->assertViewHas('teamTasks', fn ($tasks) => $tasks->pluck('content_plan_id')->all() === [$first->id, $later->id]);
        $this->artisan('team:remind')->assertSuccessful();
        $this->artisan('team:remind')->assertSuccessful();
        $this->assertSame(1, DB::table('team_notices')->where('team_workflow_id', $first->teamWorkflow()->value('id'))
            ->where('message', 'Tugas melewati tenggat')->count());
    }

    public function test_admin_overview_shows_all_personnel_and_deduplicates_workload(): void
    {
        $inactive = User::factory()->create(['role' => 'pic', 'name' => 'Cam-Edit nonaktif QA', 'is_active' => false]);
        foreach (['brief', 'production', 'published'] as $stage) {
            ContentPlan::factory()->for($this->brand)->create()->teamWorkflow()->create([
                'stage' => $stage,
                'writer_id' => $this->writer->id,
                'producer_id' => $stage === 'production' ? $this->producer->id : $this->writer->id,
            ]);
        }
        $plan = $this->draft();
        $this->change($plan, 'send', ['producer_id' => $this->producer->id, 'uploader_id' => $this->uploader->id, 'confirmed' => 1])->assertRedirect();
        $overview = route('brands.index', ['tab' => 'overview']);

        $this->actingAs($this->admin)->get($overview)->assertOk()
            ->assertSee('Aktivitas terbaru')
            ->assertSee('Brief dikirim')
            ->assertSee($inactive->name)
            ->assertViewHas('teamRoster', function ($roster): bool {
                $writer = $roster->firstWhere('person.id', $this->writer->id);

                return $roster->count() === 5 && [$writer['active'], $writer['waiting'], $writer['done']] === [1, 2, 1];
            });

        $this->actingAs($this->writer)->get($overview)->assertOk()
            ->assertDontSee('Aktivitas terbaru')
            ->assertDontSee($inactive->name)
            ->assertViewHas('teamRoster', fn ($roster) => $roster->isEmpty());
    }

    public function test_overview_and_calendar_share_the_past_schedule_flag(): void
    {
        $this->travelTo(Carbon::parse('2026-12-05 12:00', 'Asia/Jakarta'));
        foreach (['Terlambat' => ['09:00', 'brief'], 'Mendatang' => ['18:00', 'brief'], 'Sudah tayang' => ['08:00', 'published']] as $headline => [$time, $stage]) {
            ContentPlan::factory()->for($this->brand)->create([
                'headline' => $headline, 'posting_date' => '2026-12-05', 'posting_time' => $time,
            ])->teamWorkflow()->create(['stage' => $stage, 'writer_id' => $this->writer->id]);
        }

        $calendar = route('brands.index', ['tab' => 'calendar', 'period' => '2026-12', 'status' => 'late', 'view' => 'agenda']);
        $this->actingAs($this->admin)->get(route('brands.index', ['tab' => 'overview']))->assertOk()
            ->assertSee('1 lewat jadwal tayang')->assertSee($calendar);
        $this->get($calendar)->assertOk()
            ->assertViewHas('studioPlans', fn ($plans) => $plans->where('is_late', true)->pluck('headline')->all() === ['Terlambat']);
    }

    public function test_copywriter_workspace_opens_the_nearest_month_of_their_own_tasks(): void
    {
        $this->travelTo(Carbon::parse('2026-12-05 12:00', 'Asia/Jakarta'));
        $other = User::factory()->create(['role' => 'copywriter']);
        ContentPlan::factory()->for($this->brand)->create(['posting_date' => '2026-12-06', 'headline' => 'Brief anggota lain'])
            ->teamWorkflow()->create(['writer_id' => $other->id]);
        ContentPlan::factory()->for($this->brand)->create(['posting_date' => '2027-01-07', 'headline' => 'Brief saya di Januari'])
            ->teamWorkflow()->create(['writer_id' => $this->writer->id]);

        $this->actingAs($this->writer)->get(route('brands.workspace', $this->brand))->assertOk()
            ->assertSee('Content Planner · Januari 2027')->assertSee('Brief saya di Januari')->assertDontSee('Brief anggota lain');
        $this->actingAs($this->admin)->get(route('brands.workspace', $this->brand))->assertOk()
            ->assertSee('Content Planner · Desember 2026')->assertSee('Brief anggota lain');
    }

    public function test_changed_role_moves_incompatible_tasks_into_review_and_stops_deadline_reminders(): void
    {
        $plan = $this->draft();
        $plan->teamWorkflow()->update(['brief_due_at' => now()->subHour()]);
        $this->writer->update(['role' => 'uploader']);

        $this->actingAs($this->writer->fresh())->get(route('brands.index', ['tab' => 'space']))
            ->assertOk()->assertViewHas('teamPersonal', ['active' => 0, 'waiting' => 0, 'done' => 0])
            ->assertViewHas('teamTasks', fn ($tasks) => $tasks->total() === 0);
        $this->artisan('team:remind')->assertSuccessful();
        $this->assertDatabaseMissing('team_notices', ['user_id' => $this->writer->id, 'message' => 'Tugas melewati tenggat']);

        $this->actingAs($this->admin)->get(route('brands.index', ['tab' => 'space', 'tasks' => 'review', 'review_reason' => 'owner']))
            ->assertOk()->assertViewHas('teamReview', fn ($review) => $review->pluck('id')->all() === [$plan->id]);
        $this->get(route('brands.index', ['tab' => 'overview']))->assertOk()
            ->assertViewHas('teamRoster', fn ($roster) => $roster->firstWhere('person.id', $this->writer->id)['active'] === 0);
    }

    public function test_review_filters_combine_brand_month_and_reason(): void
    {
        $unassigned = ContentPlan::factory()->for($this->brand)->create(['posting_date' => '2026-12-01', 'is_made' => false]);
        $legacy = ContentPlan::factory()->for($this->brand)->create(['posting_date' => '2026-12-02', 'is_made' => true]);
        ContentPlan::factory()->for($this->brand)->create(['posting_date' => '2026-11-30', 'is_made' => false]);
        ContentPlan::factory()->create(['posting_date' => '2026-12-02', 'is_made' => false]);
        ContentPlan::factory()->for($this->brand)->create(['posting_date' => '2026-12-05', 'is_made' => true])
            ->teamWorkflow()->create(['stage' => 'published']);

        $filters = ['tab' => 'space', 'tasks' => 'review', 'review_brand' => $this->brand->id, 'review_month' => '2026-12'];
        foreach (['unassigned' => $unassigned, 'legacy' => $legacy] as $reason => $expected) {
            $this->actingAs($this->admin)->get(route('brands.index', [...$filters, 'review_reason' => $reason]))
                ->assertOk()->assertViewHas('teamReview', fn ($review) => $review->pluck('id')->all() === [$expected->id]);
        }
    }

    public function test_bell_prioritizes_old_unread_notices_and_history_is_private_and_paginated(): void
    {
        $plan = $this->draft();
        $work = $plan->teamWorkflow;
        for ($index = 0; $index < 22; $index++) {
            DB::table('team_notices')->insert([
                'user_id' => $this->writer->id, 'team_workflow_id' => $work->id, 'source_key' => "qa-history-$index",
                'message' => "Pengingat QA $index", 'created_at' => now(), 'read_at' => $index === 0 ? null : now(),
            ]);
        }

        $this->get(route('team.notices'))->assertOk()
            ->assertJsonPath('unread', 1)->assertJsonCount(12, 'items')->assertJsonPath('items.0.message', 'Pengingat QA 0');
        $this->get(route('team.notices.history', ['unread' => 1]))->assertOk()
            ->assertSee('Pengingat QA 0')->assertDontSee('Pengingat QA 21');
        $this->get(route('team.notices.history', ['page' => 2]))->assertOk()->assertSee('Pengingat QA 0');
        $this->actingAs($this->producer)->get(route('team.notices.history'))->assertOk()->assertDontSee('Pengingat QA 0');
    }

    private function draft(): ContentPlan
    {
        $this->actingAs($this->writer)->post(route('contents.store', $this->brand), $this->brief())->assertRedirect()->assertSessionHasNoErrors();

        return ContentPlan::latest('id')->firstOrFail();
    }

    private function brief(array $override = []): array
    {
        return array_replace([
            'posting_date' => now()->addDays(3)->toDateString(), 'posting_time' => '18:30',
            'type' => 'story', 'platforms' => ['instagram' => '1', 'tiktok' => '1'],
            'headline' => 'Story tim terjadwal', 'detail_html' => '<p>Rahasia konsep</p>',
        ], $override);
    }

    private function change(ContentPlan $plan, string $action, array $fields = [])
    {
        $work = $plan->teamWorkflow()->first();
        $defaults = ['version' => $work?->version ?? 1];
        if ($action === 'handoff' && $work?->package) {
            $defaults['material_revision'] = $work->package->material_revision;
        }

        return $this->post(route('team.change', [$plan, $action]), array_replace($defaults, $fields));
    }
}
