<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class ContentPlanPdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config([
            'filesystems.media_disk' => 'public',
            'filesystems.media_visibility' => 'private',
        ]);
    }

    public function test_preview_page_has_direct_pdf_actions(): void
    {
        [$user, $contentPlan] = $this->contentPlanFixture();

        $this->actingAs($user)
            ->get(route('contents.preview', $contentPlan))
            ->assertOk()
            ->assertSee('Preview PDF')
            ->assertSee('Download PDF')
            ->assertSee(route('contents.pdf.preview', $contentPlan), false)
            ->assertSee(route('contents.pdf.download', $contentPlan), false)
            ->assertDontSee('Print / PDF')
            ->assertDontSee('>Share<', false);
    }

    public function test_owner_can_preview_and_download_a_generated_pdf(): void
    {
        [$user, $contentPlan] = $this->contentPlanFixture();

        $preview = $this->actingAs($user)->get(route('contents.pdf.preview', $contentPlan));
        $preview->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('private', $preview->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $preview->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=0', $preview->headers->get('Cache-Control'));
        $this->assertStringStartsWith('inline;', $preview->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $preview->getContent());

        $download = $this->actingAs($user)->get(route('contents.pdf.download', $contentPlan));
        $download->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('attachment;', $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('campaign-launch-brief', $download->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $download->getContent());
    }

    public function test_pdf_embeds_the_current_app_logo_and_simulation_brand_svg(): void
    {
        [$user, $contentPlan] = $this->contentPlanFixture();
        $logoPath = "brands/{$contentPlan->brand_id}/logo.svg";
        Storage::disk('public')->put($logoPath, '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"><circle cx="20" cy="20" r="20" fill="#604733"/></svg>');
        $contentPlan->brand->update(['logo_path' => $logoPath]);
        $pdfData = [];
        View::composer('contents.pdf', function ($view) use (&$pdfData): void {
            $pdfData = $view->getData();
        });

        $response = $this->actingAs($user)->get(route('contents.pdf.download', $contentPlan));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $pdfData['brandLogoDataUri']);
        $this->assertSame('data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/imm-logo-on-light.png'))), $pdfData['logoDataUri']);
    }

    public function test_pdf_actions_require_authentication_and_are_shared_with_active_members(): void
    {
        [$owner, $contentPlan] = $this->contentPlanFixture();
        $otherUser = User::factory()->create(['role' => 'pic']);

        $this->get(route('contents.pdf.preview', $contentPlan))->assertRedirect(route('login'));
        $this->actingAs($otherUser)->get(route('contents.pdf.preview', $contentPlan))->assertOk();
        $this->actingAs($otherUser)->get(route('contents.pdf.download', $contentPlan))->assertOk();

        $this->actingAs($owner)
            ->get(route('contents.print', $contentPlan))
            ->assertRedirect(route('contents.pdf.preview', $contentPlan));
    }

    public function test_pdf_keeps_missing_image_slots_and_optimizes_available_images_without_touching_originals(): void
    {
        [$user, $plan] = $this->contentPlanFixture();
        $plan->images()->delete();
        $image = UploadedFile::fake()->image('large.png', 1600, 1200);
        $original = file_get_contents($image->getRealPath());
        for ($index = 0; $index < 12; $index++) {
            $path = "fixture-private/$index.png";
            if ($index !== 1) {
                Storage::disk('public')->put($path, $original);
            }
            $plan->images()->create([
                'file_path' => $path, 'original_name' => "Slot $index", 'mime_type' => 'image/png',
                'file_size' => strlen($original), 'sort_order' => $index,
            ]);
        }
        $slots = null;
        View::composer('contents.pdf', function ($view) use (&$slots): void {
            $slots = $view->getData()['pdfImages'];
        });
        $this->actingAs($user)->get(route('contents.pdf.preview', $plan))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertCount(12, $slots);
        $this->assertSame('Slot 1', $slots[1]['name']);
        $this->assertNull($slots[1]['src']);
        $this->assertCount(11, $slots->whereNotNull('src'));
        $decoded = base64_decode(explode(',', $slots[0]['src'], 2)[1], true);
        $this->assertSame(1050, getimagesizefromstring($decoded)[0]);
        $this->assertSame($original, Storage::disk('public')->get('fixture-private/0.png'));
        $plan->images()->where('sort_order', '>=', 3)->delete();
        $this->get(route('contents.pdf.preview', $plan))->assertOk();
        $this->assertCount(3, $slots);
        $this->assertCount(2, $slots->whereNotNull('src'));
        Storage::disk('public')->delete(['fixture-private/0.png', 'fixture-private/2.png']);
        $this->get(route('contents.pdf.preview', $plan))->assertOk();
        $this->assertCount(3, $slots);
        $this->assertCount(0, $slots->whereNotNull('src'));
        $plan->images()->delete();
        $this->get(route('contents.pdf.preview', $plan))->assertOk();
        $this->assertCount(0, $slots);
    }

    private function contentPlanFixture(): array
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create(['name' => 'Invitationery Asia']);
        $contentPlan = ContentPlan::factory()->for($brand)->create([
            'posting_date' => '2026-06-20',
            'posting_time' => '15:00',
            'headline' => 'Campaign Launch Brief',
            'detail_html' => '<p>Susun hook, value, dan call to action.</p>',
            'note_html' => '<p>Pastikan aset sudah mendapat approval.</p>',
            'document_link' => 'https://example.com/campaign-brief',
            'platforms' => ['instagram' => true, 'tiktok' => true],
        ]);
        $imagePath = "brands/{$brand->id}/contents/{$contentPlan->id}/campaign-cover.png";
        Storage::disk('public')->put($imagePath, file_get_contents(public_path('images/IMM.png')));
        $contentPlan->images()->create([
            'file_path' => $imagePath,
            'original_name' => 'campaign-cover.png',
            'mime_type' => 'image/png',
            'file_size' => Storage::disk('public')->size($imagePath),
            'sort_order' => 0,
        ]);

        return [$user, $contentPlan];
    }
}
