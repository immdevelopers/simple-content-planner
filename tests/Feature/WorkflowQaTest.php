<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\DrivePackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkflowQaTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_pic_users_confirming_the_same_job_do_not_undo_each_other(): void
    {
        $plan = ContentPlan::factory()->create(['is_made' => false]);
        $first = User::factory()->create(['role' => 'pic']);
        $second = User::factory()->create(['role' => 'pic']);
        foreach ([$first, $second, $first] as $user) {
            $this->actingAs($user)->patchJson(route('contents.toggle-made', $plan), ['is_made' => true])
                ->assertOk()->assertJsonPath('is_made', true);
        }
        $this->assertTrue($plan->fresh()->is_made);
        foreach ([$first, $second] as $user) {
            $this->actingAs($user)->patchJson(route('contents.toggle-made', $plan), ['is_made' => false])
                ->assertOk()->assertJsonPath('is_made', false);
        }
    }

    public function test_invalid_completion_values_are_rejected_without_mutating_the_plan(): void
    {
        $plan = ContentPlan::factory()->create(['is_made' => false]);
        $this->actingAs(User::factory()->create(['role' => 'pic']))
            ->patchJson(route('contents.toggle-made', $plan), ['is_made' => 'not-a-boolean'])
            ->assertUnprocessable()->assertJsonValidationErrors('is_made');
        $this->assertFalse($plan->fresh()->is_made);
    }

    public function test_timeline_and_feed_forms_submit_explicit_completion_intent(): void
    {
        $brand = Brand::factory()->create();
        ContentPlan::factory()->for($brand)->create(['posting_date' => '2026-11-25', 'is_made' => false]);
        ContentPlan::factory()->for($brand)->create(['posting_date' => '2026-11-26', 'is_made' => true]);
        $this->actingAs(User::factory()->create(['role' => 'pic']));
        foreach (['timeline', 'feed'] as $view) {
            $this->get(route('brands.workspace', ['brand' => $brand, 'year' => 2026, 'month' => 11, 'view' => $view]))
                ->assertOk()->assertSee('name="is_made" value="1"', false)->assertSee('name="is_made" value="0"', false);
        }
    }

    public function test_inactive_ajax_requests_receive_an_error_instead_of_a_login_redirect(): void
    {
        $brand = Brand::factory()->create();
        $inactive = User::factory()->create(['role' => 'pic', 'is_active' => false]);
        $this->actingAs($inactive)->getJson(route('drive.planner-options', $brand))
            ->assertForbidden()->assertJsonStructure(['message']);
        $this->assertGuest();
    }

    public function test_html_platform_values_stay_disabled_through_planner_edit_and_drive_sync(): void
    {
        $brand = Brand::factory()->create();
        $writer = User::factory()->create(['role' => 'copywriter']);
        $pic = User::factory()->create(['role' => 'pic']);
        $payload = ['posting_date' => '2026-11-28', 'type' => 'carousel', 'headline' => 'Platform tetap',
            'platforms' => ['instagram' => '1', 'tiktok' => '0']];
        $this->actingAs($writer)->post(route('contents.store', $brand), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $plan = ContentPlan::firstOrFail();
        $this->assertSame(['instagram' => true, 'tiktok' => false], $plan->platforms);
        $this->actingAs($pic)->post(route('drive.packages.store', $brand), ['brand_id' => $brand->id,
            'planner_month' => '2026-11', 'content_plan_id' => $plan->id, 'caption' => 'Caption final'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($writer)->put(route('contents.update', $plan), [...$payload, 'headline' => 'Judul direvisi'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['instagram' => true, 'tiktok' => false], $plan->fresh()->platforms);
        $this->assertSame(['instagram'], DrivePackage::firstOrFail()->platforms);
    }
}
