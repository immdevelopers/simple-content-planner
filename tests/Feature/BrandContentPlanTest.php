<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\ContentType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BrandContentPlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['filesystems.media_disk' => 'public', 'filesystems.media_visibility' => 'private']);
    }

    public function test_user_can_create_update_and_delete_own_brand(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('brands.store'), ['name' => 'Brand Saya'])
            ->assertRedirect(route('brands.index', ['tab' => 'brand']));
        $brand = Brand::query()->firstOrFail();

        $this->actingAs($user)->put(route('brands.update', $brand), ['name' => 'Brand Baru'])
            ->assertRedirect();
        $this->assertDatabaseHas('brands', ['id' => $brand->id, 'name' => 'Brand Baru', 'slug' => 'brand-baru']);

        $this->actingAs($user)->delete(route('brands.destroy', $brand))
            ->assertRedirect(route('brands.index', ['tab' => 'brand']));
        $this->assertDatabaseMissing('brands', ['id' => $brand->id]);
    }

    public function test_flash_message_renders_as_a_dismissible_timed_toast(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['success' => 'Brand berhasil diperbarui.'])
            ->get(route('brands.index'))
            ->assertOk()
            ->assertSee('Brand berhasil diperbarui.')
            ->assertSee('data-toast', false)
            ->assertSee('data-toast-duration="5000"', false)
            ->assertSee('data-toast-close', false)
            ->assertSee('aria-label="Tutup notifikasi"', false);
    }

    public function test_brand_card_count_opens_the_nearest_scheduled_month(): void
    {
        CarbonImmutable::setTestNow(
            CarbonImmutable::create(2026, 6, 20, 10, 0, 0, 'Asia/Jakarta'),
        );

        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create(['name' => 'Brand Juli']);
        ContentPlan::factory()->count(2)->for($brand)->create([
            'posting_date' => '2026-07-01',
        ]);

        $this->actingAs($user)
            ->get(route('brands.index'))
            ->assertOk()
            ->assertSee('2 konten total');

        $this->actingAs($user)
            ->get(route('brands.workspace', $brand))
            ->assertOk()
            ->assertSee('Content Planner · Juli 2026')
            ->assertSee('01 Jul 2026');

        CarbonImmutable::setTestNow();
    }

    public function test_pic_cannot_update_brand(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create(['role' => 'pic']);
        $brand = Brand::factory()->for($owner)->create();

        $this->actingAs($other)->put(route('brands.update', $brand), ['name' => 'Dicuri'])
            ->assertForbidden();
    }

    public function test_logo_upload_is_stored_as_object_key_and_replacement_deletes_old_object(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('brands.store'), [
            'name' => 'Visual Brand',
            'logo' => UploadedFile::fake()->image('logo.jpg', 200, 200),
        ])->assertRedirect();

        $brand = Brand::query()->firstOrFail();
        $this->assertStringStartsWith("brands/{$user->id}/logos/", $brand->logo_path);
        $this->assertStringEndsWith('.webp', $brand->logo_path);
        $this->assertStringNotContainsString('base64', $brand->logo_path);
        Storage::disk('public')->assertExists($brand->logo_path);
        $logoInfo = getimagesizefromstring(Storage::disk('public')->get($brand->logo_path));
        $this->assertSame('image/webp', $logoInfo['mime']);
        $this->assertLessThanOrEqual(512, max($logoInfo[0], $logoInfo[1]));
        $oldKey = $brand->logo_path;
        $this->assertStringContainsString('?v=', $brand->logoUrl());

        $this->actingAs($user)->put(route('brands.update', $brand), [
            'name' => $brand->name,
            'logo' => UploadedFile::fake()->image('new-logo.png', 200, 200),
        ])->assertRedirect();

        $this->assertNotSame($oldKey, $brand->fresh()->logo_path);
        Storage::disk('public')->assertExists($oldKey);
        $this->artisan('media:cleanup')->assertSuccessful();
        Storage::disk('public')->assertMissing($oldKey);
        Storage::disk('public')->assertExists($brand->fresh()->logo_path);
    }

    public function test_user_can_remove_an_existing_brand_logo(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create([
            'logo_path' => "brands/{$user->id}/logos/old-logo.png",
        ]);
        Storage::disk('public')->put($brand->logo_path, 'old-logo');

        $this->actingAs($user)->put(route('brands.update', $brand), [
            'name' => $brand->name,
            'remove_logo' => true,
        ])->assertRedirect();

        $this->assertNull($brand->fresh()->logo_path);
        $this->artisan('media:cleanup')->assertSuccessful();
        Storage::disk('public')->assertMissing("brands/{$user->id}/logos/old-logo.png");
    }

    public function test_content_crud_validation_filters_and_sorting_work(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $payload = [
            'posting_date' => '2026-06-20',
            'posting_time' => '18:30',
            'type' => 'reels',
            'platforms' => ['instagram' => true, 'tiktok' => false],
            'headline' => 'Konten Kedua',
            'detail_html' => '<p onclick="bad()">Detail <strong>aman</strong></p><script>alert(1)</script>',
            'note_html' => '<p>Catatan</p>',
            'document_link' => 'https://example.com/doc',
            'images' => [UploadedFile::fake()->image('content.jpg', 600, 600)],
        ];

        $this->actingAs($user)->post(route('contents.store', $brand), $payload)->assertRedirect();
        $plan = ContentPlan::query()->firstOrFail();
        $this->assertStringNotContainsString('script', $plan->detail_html);
        $this->assertStringNotContainsString('onclick', $plan->detail_html);
        $this->assertDatabaseCount('content_images', 1);
        $storedImage = $plan->images()->first();
        Storage::disk('public')->assertExists($storedImage->file_path);
        $this->assertSame('image/webp', $storedImage->mime_type);
        $this->assertSame(
            Storage::disk('public')->size($storedImage->file_path),
            $storedImage->file_size,
        );

        ContentPlan::factory()->for($brand)->create([
            'posting_date' => '2026-06-10',
            'posting_time' => '09:00',
            'type' => 'carousel',
            'headline' => 'Konten Pertama',
        ]);
        ContentPlan::factory()->for($brand)->create([
            'posting_date' => '2026-07-01',
            'headline' => 'Bulan Lain',
        ]);

        $this->actingAs($user)->get(route('brands.workspace', ['brand' => $brand, 'year' => 2026, 'month' => 6]))
            ->assertOk()
            ->assertSeeInOrder(['Konten Pertama', 'Konten Kedua'])
            ->assertDontSee('<div class="headline">Bulan Lain</div>', false);

        $this->actingAs($user)->get(route('brands.workspace', ['brand' => $brand, 'year' => 2026, 'month' => 6, 'type' => 'reels']))
            ->assertSee('Konten Kedua')
            ->assertDontSee('<div class="headline">Konten Pertama</div>', false);

        $this->actingAs($user)->get(route('brands.workspace', ['brand' => $brand, 'year' => 2026, 'month' => 6, 'view' => 'feed']))
            ->assertSeeInOrder(['Konten Kedua', 'Konten Pertama']);

        $this->actingAs($user)->patch(route('contents.toggle-made', $plan))->assertRedirect();
        $this->assertTrue($plan->fresh()->is_made);

        $key = $plan->images()->first()->file_path;
        $this->actingAs($user)->delete(route('contents.destroy', $plan))->assertRedirect();
        $this->artisan('media:cleanup')->assertSuccessful();
        Storage::disk('public')->assertMissing($key);
    }

    public function test_content_media_update_can_keep_remove_and_add_images_together(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $plan = ContentPlan::factory()->for($brand)->create();
        $kept = $plan->images()->create([
            'file_path' => "brands/{$brand->id}/contents/{$plan->id}/keep.jpg",
            'original_name' => 'keep.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 100,
            'sort_order' => 0,
        ]);
        $removed = $plan->images()->create([
            'file_path' => "brands/{$brand->id}/contents/{$plan->id}/remove.jpg",
            'original_name' => 'remove.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 100,
            'sort_order' => 1,
        ]);
        Storage::disk('public')->put($kept->file_path, 'keep');
        Storage::disk('public')->put($removed->file_path, 'remove');

        $this->actingAs($user)->put(route('contents.update', $plan), [
            'posting_date' => '2026-06-20',
            'posting_time' => '18:30',
            'type' => 'carousel',
            'platforms' => ['instagram' => true, 'tiktok' => false],
            'headline' => 'Media diperbarui',
            'retain_images' => [$kept->id],
            'images' => [UploadedFile::fake()->image('new-image.png', 600, 600)],
        ])->assertRedirect();

        $this->assertDatabaseHas('content_images', ['id' => $kept->id, 'sort_order' => 0]);
        $this->assertDatabaseMissing('content_images', ['id' => $removed->id]);
        $this->assertDatabaseHas('content_images', [
            'content_plan_id' => $plan->id,
            'original_name' => 'new-image.png',
            'sort_order' => 1,
        ]);
        Storage::disk('public')->assertExists($kept->file_path);
        $this->artisan('media:cleanup')->assertSuccessful();
        Storage::disk('public')->assertMissing($removed->file_path);
        Storage::disk('public')->assertExists(
            $plan->images()->where('original_name', 'new-image.png')->firstOrFail()->file_path,
        );
    }

    public function test_content_media_update_rejects_more_than_twelve_total_images(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $plan = ContentPlan::factory()->for($brand)->create();

        $retainedIds = collect(range(1, 10))->map(function (int $index) use ($plan): int {
            return $plan->images()->create([
                'file_path' => "brands/{$plan->brand_id}/contents/{$plan->id}/{$index}.jpg",
                'original_name' => "{$index}.jpg",
                'mime_type' => 'image/jpeg',
                'file_size' => 100,
                'sort_order' => $index - 1,
            ])->id;
        })->all();

        $this->actingAs($user)->put(route('contents.update', $plan), [
            'posting_date' => '2026-06-20',
            'type' => 'carousel',
            'platforms' => ['instagram' => true, 'tiktok' => false],
            'headline' => 'Terlalu banyak media',
            'retain_images' => $retainedIds,
            'images' => [
                UploadedFile::fake()->image('new-1.png'),
                UploadedFile::fake()->image('new-2.png'),
                UploadedFile::fake()->image('new-3.png'),
            ],
        ])->assertSessionHasErrors('images');
    }

    public function test_user_can_create_and_reuse_a_custom_content_type_for_one_brand(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $otherBrand = Brand::factory()->for($user)->create();
        $payload = [
            'posting_date' => '2026-06-18',
            'posting_time' => '10:00',
            'type' => '__new',
            'new_type' => 'UGC Video',
            'platforms' => ['instagram' => true, 'tiktok' => false],
            'headline' => 'Konten UGC Pertama',
        ];

        $this->assertSame(4, $brand->contentTypes()->where('is_default', true)->count());

        $this->actingAs($user)
            ->post(route('contents.store', $brand), $payload)
            ->assertRedirect();

        $this->assertDatabaseHas('content_types', [
            'brand_id' => $brand->id,
            'name' => 'UGC Video',
            'slug' => 'ugc-video',
            'is_default' => false,
        ]);
        $this->assertDatabaseHas('content_plans', [
            'brand_id' => $brand->id,
            'headline' => 'Konten UGC Pertama',
            'type' => 'ugc-video',
        ]);

        $payload['type'] = 'ugc-video';
        $payload['new_type'] = null;
        $payload['headline'] = 'Konten UGC Kedua';
        $this->actingAs($user)
            ->post(route('contents.store', $brand), $payload)
            ->assertRedirect();

        $this->assertSame(1, ContentType::query()
            ->where('brand_id', $brand->id)
            ->where('slug', 'ugc-video')
            ->count());

        $this->actingAs($user)
            ->get(route('brands.workspace', [
                'brand' => $brand,
                'year' => 2026,
                'month' => 6,
                'type' => 'ugc-video',
            ]))
            ->assertOk()
            ->assertSee('UGC Video')
            ->assertSee('Konten UGC Pertama')
            ->assertSee('Konten UGC Kedua');

        $payload['headline'] = 'Tidak boleh lintas brand';
        $this->actingAs($user)
            ->post(route('contents.store', $otherBrand), $payload)
            ->assertSessionHasErrors('type');
    }

    public function test_posting_time_uses_a_locale_independent_twenty_four_hour_picker(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();

        $this->actingAs($user)
            ->get(route('brands.workspace', $brand))
            ->assertOk()
            ->assertSee('data-time-hour', false)
            ->assertSee('data-time-minute', false)
            ->assertSee('value="15"', false)
            ->assertSee('name="posting_time" type="hidden" value="18:30"', false)
            ->assertDontSee('name="posting_time" type="time"', false);
    }

    public function test_stat_cards_filter_timeline_and_feed_by_type_and_status(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        ContentPlan::factory()->for($brand)->create([
            'posting_date' => '2026-06-10',
            'type' => 'carousel',
            'headline' => 'Carousel Selesai',
            'is_made' => true,
        ]);
        ContentPlan::factory()->for($brand)->create([
            'posting_date' => '2026-06-11',
            'type' => 'carousel',
            'headline' => 'Carousel Belum',
            'is_made' => false,
        ]);
        ContentPlan::factory()->for($brand)->create([
            'posting_date' => '2026-06-12',
            'type' => 'reels',
            'headline' => 'Reels Selesai',
            'is_made' => true,
        ]);

        $madeTimeline = $this->actingAs($user)->get(route('brands.workspace', [
            'brand' => $brand,
            'year' => 2026,
            'month' => 6,
            'status' => 'dibuat',
        ]));
        $madeTimeline->assertOk()
            ->assertSee('<div class="headline">Carousel Selesai</div>', false)
            ->assertSee('<div class="headline">Reels Selesai</div>', false)
            ->assertDontSee('<div class="headline">Carousel Belum</div>', false)
            ->assertSee('Status: Sudah dibuat')
            ->assertSee('Reset filter')
            ->assertSee('aria-label="Filter 2 konten yang sudah dibuat"', false)
            ->assertSee(route('brands.workspace', [
                'brand' => $brand,
                'year' => 2026,
                'month' => 6,
                'type' => 'semua',
                'status' => 'semua',
                'view' => 'timeline',
            ]));

        $filteredFeed = $this->actingAs($user)->get(route('brands.workspace', [
            'brand' => $brand,
            'year' => 2026,
            'month' => 6,
            'type' => 'carousel',
            'status' => 'belum',
            'view' => 'feed',
        ]));
        $filteredFeed->assertOk()
            ->assertSee('<div class="feed-title">Carousel Belum</div>', false)
            ->assertDontSee('<div class="feed-title">Carousel Selesai</div>', false)
            ->assertDontSee('<div class="feed-title">Reels Selesai</div>', false)
            ->assertSee('Status: Belum dibuat')
            ->assertSee('aria-current="page"', false)
            ->assertSee(route('brands.workspace', [
                'brand' => $brand,
                'year' => 2026,
                'month' => 6,
                'type' => 'carousel',
                'status' => 'belum',
                'view' => 'timeline',
            ]));
    }

    public function test_content_modal_explains_that_the_draft_is_preserved(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();

        $this->actingAs($user)
            ->get(route('brands.workspace', $brand))
            ->assertOk()
            ->assertSee('Draft tetap tersimpan saat form ditutup selama halaman belum dimuat ulang.')
            ->assertSee('data-close-modal', false);
    }

    public function test_calendar_shows_five_clickable_reminders_and_schedules_for_each_date(): void
    {
        CarbonImmutable::setTestNow(
            CarbonImmutable::create(2026, 6, 10, 10, 0, 0, 'Asia/Jakarta'),
        );

        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        ContentPlan::factory()->for($brand)->create([
            'posting_date' => '2026-06-11',
            'posting_time' => '18:30',
            'headline' => 'Konten Besok',
        ]);
        ContentPlan::factory()->for($brand)->create([
            'posting_date' => '2026-06-11',
            'posting_time' => '20:00',
            'headline' => 'Konten Besok Kedua',
        ]);
        ContentPlan::factory()->for($brand)->create([
            'posting_date' => '2026-06-14',
            'posting_time' => '09:00',
            'headline' => 'Konten Berikutnya',
        ]);
        foreach ([15, 16, 17] as $day) {
            ContentPlan::factory()->for($brand)->create([
                'posting_date' => "2026-06-{$day}",
                'posting_time' => '10:00',
                'headline' => "Konten Tanggal {$day}",
            ]);
        }

        $response = $this->actingAs($user)
            ->get(route('brands.workspace', ['brand' => $brand, 'year' => 2026, 'month' => 6]))
            ->assertOk()
            ->assertSee('Jadwal terdekat besok pukul 18.30.')
            ->assertSee('Jadwal terdekat besok pukul 20.00.')
            ->assertSee('Jadwal terdekat 4 hari lagi pukul 09.00.')
            ->assertSee('11 Jun 2026')
            ->assertSee('Jadwal mendatang')
            ->assertDontSee('Besok ada konten Konten Besok.')
            ->assertSee('aria-controls="calendar-schedule-11"', false)
            ->assertSee('id="calendar-schedule-11"', false)
            ->assertSee('Konten Besok Kedua');

        $this->assertSame(5, substr_count($response->getContent(), 'class="calendar-reminder-item"'));

        CarbonImmutable::setTestNow();
    }

    public function test_content_rejects_invalid_type_no_platform_and_pic_creation(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $payload = [
            'posting_date' => '2026-06-10',
            'type' => 'unknown-type',
            'platforms' => ['instagram' => false, 'tiktok' => false],
            'headline' => 'Invalid',
        ];

        $this->actingAs($user)->post(route('contents.store', $brand), $payload)
            ->assertSessionHasErrors(['type', 'platforms']);

        $foreignBrand = Brand::factory()->create();
        $payload['type'] = 'single';
        $payload['platforms']['instagram'] = true;
        $this->actingAs(User::factory()->create(['role' => 'pic']))->post(route('contents.store', $foreignBrand), $payload)->assertForbidden();
    }

    public function test_admin_can_update_content_but_pic_cannot(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create(['role' => 'pic']);
        $plan = ContentPlan::factory()->for(Brand::factory()->for($owner))->create();
        $payload = [
            'posting_date' => '2026-06-15',
            'posting_time' => '10:30',
            'type' => 'single',
            'platforms' => ['instagram' => true, 'tiktok' => true],
            'headline' => 'Headline Diperbarui',
        ];

        $this->actingAs($owner)->put(route('contents.update', $plan), $payload)->assertRedirect();
        $this->assertDatabaseHas('content_plans', ['id' => $plan->id, 'headline' => 'Headline Diperbarui']);

        $this->actingAs($other)->put(route('contents.update', $plan), $payload)->assertForbidden();
    }

    public function test_invalid_and_oversized_uploads_are_rejected(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();

        $this->actingAs($user)->post(route('brands.store'), [
            'name' => 'Bad Logo',
            'logo' => UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('logo');

        $this->actingAs($user)->post(route('contents.store', $brand), [
            'posting_date' => '2026-06-15',
            'type' => 'single',
            'platforms' => ['instagram' => true, 'tiktok' => false],
            'headline' => 'Upload besar',
            'images' => [UploadedFile::fake()->image('large.jpg')->size(6000)],
        ])->assertSessionHasErrors('images.0');
    }

    public function test_deleting_brand_cascades_records_and_nested_media(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create(['logo_path' => 'brands/1/logos/logo.jpg']);
        $plan = ContentPlan::factory()->for($brand)->create();
        $image = $plan->images()->create([
            'file_path' => "brands/{$brand->id}/contents/{$plan->id}/image.jpg",
            'original_name' => 'image.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 10, 'sort_order' => 0,
        ]);
        Storage::disk('public')->put($brand->logo_path, 'logo');
        Storage::disk('public')->put($image->file_path, 'image');

        $this->actingAs($user)->delete(route('brands.destroy', $brand))->assertRedirect();

        $this->assertDatabaseMissing('content_plans', ['id' => $plan->id]);
        $this->assertDatabaseMissing('content_images', ['id' => $image->id]);
        $this->artisan('media:cleanup')->assertSuccessful();
        Storage::disk('public')->assertMissing($brand->logo_path);
        Storage::disk('public')->assertMissing($image->file_path);
    }
}
