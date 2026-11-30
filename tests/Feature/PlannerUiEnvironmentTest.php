<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PlannerUiEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_planner_pages_have_no_links_to_removed_modules_and_module_endpoints_are_disabled(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $plan = ContentPlan::factory()->for($brand)->create();
        foreach (['brands.index', 'brands.workspace', 'contents.preview', 'contents.detail'] as $route) {
            $parameters = match ($route) {
                'brands.workspace' => $brand, 'contents.preview', 'contents.detail' => $plan, default => []
            };
            $this->actingAs($user)->get(route($route, $parameters))->assertOk()
                ->assertDontSee('Ruang produksi')->assertDontSee('/production', false)->assertDontSee('Rancangan alur tim');
        }
        foreach (['/production', '/team', '/my-tasks', '/notifications', "/contents/{$plan->id}/production"] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->assertFalse(Route::has('production.index'));
        $this->assertFalse(Route::has('team.index'));
        $this->post("/contents/{$plan->id}/workflow", ['action' => 'publish'])->assertNotFound();
    }

    public function test_original_editor_and_status_are_not_locked_by_dormant_production_columns(): void
    {
        $owner = User::factory()->create();
        $brand = Brand::factory()->for($owner)->create();
        $plan = ContentPlan::factory()->for($brand)->create(['is_made' => false]);
        $plan->forceFill(['workflow_status' => 'published', 'approved_revision' => 1])->save();
        $this->actingAs($owner)->put(route('contents.update', $plan), [
            'posting_date' => '2026-11-25', 'posting_time' => '09:00', 'type' => 'reels',
            'platforms' => ['instagram' => true, 'tiktok' => false], 'headline' => 'Editor sebelumnya tetap berfungsi',
            'detail_html' => '<p>Script tersimpan</p>', 'note_html' => '<p>Catatan tersimpan</p>',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Editor sebelumnya tetap berfungsi', $plan->fresh()->headline);
        $this->patch(route('contents.toggle-made', $plan))->assertRedirect();
        $this->assertTrue($plan->fresh()->is_made);
        $this->actingAs(User::factory()->create(['role' => 'copywriter']))->patch(route('contents.toggle-made', $plan))->assertForbidden();
    }
}
