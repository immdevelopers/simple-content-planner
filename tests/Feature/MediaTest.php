<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentImage;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['filesystems.media_disk' => 'public', 'filesystems.media_visibility' => 'private']);
    }

    public function test_private_media_requires_authentication_and_is_shared_with_active_members(): void
    {
        [$owner, $image] = $this->imageFixture();
        $other = User::factory()->create(['role' => 'pic']);

        $this->get(route('media.show', $image))->assertRedirect(route('login'));
        $this->actingAs($other)->get(route('media.show', $image))->assertOk();
        $this->actingAs($owner)->get(route('media.show', $image))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, private')
            ->assertHeader('Etag', '"'.sha1($image->file_path).'"');
    }

    public function test_private_media_returns_not_modified_without_a_response_body(): void
    {
        [$owner, $image] = $this->imageFixture();

        $this->actingAs($owner)
            ->withHeader('If-None-Match', '"'.sha1($image->file_path).'"')
            ->get(route('media.show', $image))
            ->assertNotModified();
    }

    public function test_private_media_supports_unicode_filenames_for_inline_and_download_responses(): void
    {
        [$owner, $image] = $this->imageFixture();
        $image->update(['original_name' => 'Café — Produktivitas.jpg']);

        $this->actingAs($owner)
            ->get(route('media.show', $image))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Content-Disposition', 'inline; filename="Cafe - Produktivitas.jpg"; filename*=utf-8\'\'Caf%C3%A9%20%E2%80%94%20Produktivitas.jpg');

        $this->actingAs($owner)
            ->get($image->downloadUrl())
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="Cafe - Produktivitas.jpg"; filename*=utf-8\'\'Caf%C3%A9%20%E2%80%94%20Produktivitas.jpg');
    }

    public function test_missing_media_returns_404(): void
    {
        [$owner, $image] = $this->imageFixture(false);
        $this->actingAs($owner)->get(route('media.show', $image))->assertNotFound();
    }

    public function test_public_mode_uses_configured_r2_url(): void
    {
        Storage::fake('r2');
        config([
            'filesystems.media_disk' => 'r2',
            'filesystems.media_visibility' => 'public',
            'filesystems.disks.r2.url' => 'https://media.example.com',
        ]);
        $image = ContentImage::factory()->make(['file_path' => 'brands/1/contents/2/test.jpg']);

        $this->assertSame('https://media.example.com/brands/1/contents/2/test.jpg', $image->displayUrl());
    }

    public function test_bundled_demo_logo_is_served_as_an_image_in_private_mode(): void
    {
        $owner = User::factory()->create();
        $brand = Brand::factory()->for($owner)->create(['logo_path' => 'brands/demo/aruna.svg']);
        $svg = file_get_contents(resource_path('demo-brand-logos/aruna-coffee.svg'));
        Storage::disk('public')->put($brand->logo_path, $svg);

        $this->actingAs($owner)->get(route('media.brand-logo', $brand))
            ->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->assertStreamedContent($svg);
        $this->actingAs(User::factory()->create(['role' => 'copywriter']))->get(route('media.brand-logo', $brand))->assertOk();
    }

    private function imageFixture(bool $store = true): array
    {
        $owner = User::factory()->create();
        $brand = Brand::factory()->for($owner)->create();
        $plan = ContentPlan::factory()->for($brand)->create();
        $image = ContentImage::factory()->for($plan)->create(['file_path' => 'brands/1/contents/1/private.jpg']);

        if ($store) {
            Storage::disk('public')->put($image->file_path, 'image-bytes');
        }

        return [$owner, $image];
    }
}
