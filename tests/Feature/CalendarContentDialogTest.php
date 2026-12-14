<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarContentDialogTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_load_full_detail_as_a_private_fragment(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create(['name' => 'Brand Popup']);
        $plan = ContentPlan::factory()->for($brand)->create([
            'headline' => 'Konten untuk popup', 'posting_date' => '2026-11-22', 'posting_time' => '09:30',
            'detail_html' => '<p>Script <strong>lengkap</strong>.</p>', 'note_html' => '<p>Catatan produksi.</p>',
            'platforms' => ['instagram' => true, 'tiktok' => true], 'is_made' => true,
            'document_link' => 'https://example.com/brief',
        ]);
        $image = $plan->images()->create(['file_path' => 'fixtures/image.webp', 'original_name' => 'Konsep produk.webp', 'mime_type' => 'image/webp', 'file_size' => 100, 'sort_order' => 0]);

        $response = $this->actingAs($user)->get(route('contents.detail', $plan))
            ->assertOk()->assertSee('Brand Popup')->assertSee('Konten untuk popup')
            ->assertSee('09:30 WIB')->assertSee('Sudah dibuat')->assertSee('Instagram')->assertSee('TikTok')
            ->assertSee('<strong>lengkap</strong>', false)->assertSee('Catatan produksi.')
            ->assertSee('Konsep produk.webp')->assertSee($image->downloadUrl(), false)
            ->assertSee('https://example.com/brief', false)->assertDontSee('<!doctype', false);
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertDatabaseCount('content_plans', 1);
    }

    public function test_detail_requires_authentication_and_is_shared_with_active_members(): void
    {
        $plan = ContentPlan::factory()->create(['headline' => 'Shared popup content']);
        $this->get(route('contents.detail', $plan))->assertRedirect(route('login'));
        $other = User::factory()->create(['role' => 'pic']);
        $this->actingAs($other)->get(route('contents.detail', $plan))->assertOk()->assertSee('Shared popup content');
        $this->actingAs($other)->get(route('contents.detail', 999999))->assertNotFound();
    }

    public function test_popup_escapes_labels_and_sanitizes_stored_rich_text_and_document_urls(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $plan = ContentPlan::factory()->for($brand)->create([
            'headline' => '<img src=x onerror=bad()>',
            'detail_html' => '<p onclick="bad()">Aman <b>tebal</b></p><script>bad()</script><img src=x onerror="bad()"><a href="javascript:bad()">Link</a>',
            'note_html' => '<iframe src="https://example.com"></iframe><p>Catatan aman</p>',
            'document_link' => 'javascript:bad()',
        ]);
        $this->actingAs($user)->get(route('contents.detail', $plan))->assertOk()
            ->assertSee(e($plan->headline), false)->assertSee('<b>tebal</b>', false)
            ->assertSee('Catatan aman')->assertDontSee('<script', false)->assertDontSee('<iframe', false)
            ->assertDontSee('onclick=', false)->assertDontSee('href="javascript:', false)
            ->assertDontSee('Buka dokumen pendukung di tab baru');
    }

    public function test_calendar_links_have_popup_targets_and_work_without_javascript(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $plan = ContentPlan::factory()->for($brand)->create(['posting_date' => '2026-11-22']);
        $response = $this->actingAs($user)->get(route('brands.index', ['tab' => 'calendar', 'period' => '2026-11']))->assertOk()
            ->assertSee('data-calendar-content-dialog', false)->assertSee('data-content-popup', false)
            ->assertSee('data-detail-url="'.route('contents.detail', $plan).'"', false)
            ->assertSee('href="'.route('contents.preview', $plan).'"', false);
        $this->assertSame(route('contents.detail', $plan), $response['calendarPlans']->first()['detail_url']);
    }
}
