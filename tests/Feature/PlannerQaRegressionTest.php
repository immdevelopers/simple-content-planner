<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlannerQaRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function payload(): array
    {
        return ['posting_date' => '2026-11-25', 'type' => 'reels', 'headline' => 'QA planner',
            'platforms' => ['instagram' => false, 'tiktok' => true], 'detail_html' => '<p><strong>Konsep</strong> tetap utuh.</p>'];
    }

    public function test_content_can_be_saved_without_optional_posting_time(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $this->actingAs($user)->post(route('contents.store', $brand), $this->payload())
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('content_plans', ['brand_id' => $brand->id, 'headline' => 'QA planner', 'posting_time' => null]);
    }

    public function test_malformed_content_fields_return_validation_errors_instead_of_server_errors(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $plan = ContentPlan::factory()->for($brand)->create();
        foreach (['type' => ['reels'], 'new_type' => ['invalid'], 'retain_images' => 'invalid', 'platforms' => 'invalid'] as $field => $value) {
            $this->actingAs($user)->putJson(route('contents.update', $plan), array_replace($this->payload(), [$field => $value]))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
    }

    public function test_dates_outside_the_calendar_range_are_rejected(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        foreach (['1999-12-31', '2101-01-01'] as $date) {
            $this->actingAs($user)->postJson(route('contents.store', $brand), array_replace($this->payload(), ['posting_date' => $date]))
                ->assertUnprocessable()->assertJsonValidationErrors('posting_date');
        }
    }

    public function test_invalid_content_edit_recovers_the_same_edit_form_rich_text_platform_and_media(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $plan = ContentPlan::factory()->for($brand)->create(['posting_date' => '2026-11-25']);
        $image = $plan->images()->create(['file_path' => 'qa.jpg', 'original_name' => 'QA image', 'mime_type' => 'image/jpeg', 'file_size' => 10, 'sort_order' => 0]);
        $url = route('brands.workspace', ['brand' => $brand, 'year' => 2026, 'month' => 11]);
        $this->actingAs($user)->from($url)->put(route('contents.update', $plan), array_replace($this->payload(), ['headline' => '', 'retain_images' => [$image->id]]))
            ->assertSessionHasErrors('headline')->assertRedirect($url);
        $response = $this->get($url)->assertOk();
        $response->assertSee('action="'.route('contents.update', $plan).'"', false)
            ->assertSee('data-draft-context="content-'.$plan->id.'"', false)
            ->assertSee('<p><strong>Konsep</strong> tetap utuh.</p>', false)
            ->assertSee('name="retain_images[]" value="'.$image->id.'" checked', false);
        $this->assertSame(1, $brand->contentPlans()->count());
    }

    public function test_invalid_brand_edit_recovers_update_action_instead_of_creating_a_duplicate(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $url = route('brands.index');
        $this->actingAs($user)->from($url)->put(route('brands.update', $brand), ['name' => ''])
            ->assertSessionHasErrors('name')->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('action="'.route('brands.update', $brand).'"', false)
            ->assertSee('data-draft-context="brand-'.$brand->id.'"', false);
        $this->assertSame(1, $user->brands()->count());
    }
}
