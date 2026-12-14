<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\PlannerSimulationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudioManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_brand_identity_uses_name_and_logo_without_colour_settings(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('brands.store'), ['name' => 'Warna Pilihan', 'color' => '#123ABC'])->assertRedirect();
        $brand = $user->brands()->firstOrFail();
        $this->assertNull($brand->color);
        ContentPlan::factory()->for($brand)->create(['posting_date' => '2026-11-03']);
        $this->actingAs($user)->put(route('brands.update', $brand), ['name' => $brand->name, 'color' => '#FFEEDD'])->assertRedirect();
        $this->assertNull($brand->fresh()->color);
        $response = $this->actingAs($user)->get(route('brands.index', ['period' => '2026-11']));
        $response->assertOk()->assertDontSee('name="color"', false)->assertDontSee('data-brand-colour', false);
        $this->assertArrayNotHasKey('color_style', $response['calendarPlans']->first());
        $this->assertArrayNotHasKey('color', $response['calendarPlans']->first());
    }

    public function test_retired_colour_input_is_ignored_and_brand_changes_require_admin(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create(['color' => '#624432']);
        $this->actingAs($user)->put(route('brands.update', $brand), ['name' => 'Updated brand', 'color' => '#fff;display:none'])->assertRedirect();
        $this->assertSame('#624432', $brand->fresh()->color);
        $this->assertSame('Updated brand', $brand->fresh()->name);
        $brand = Brand::factory()->create(['color' => '#624432']);
        $this->actingAs(User::factory()->create(['role' => 'pic']))->put(route('brands.update', $brand), ['name' => $brand->name, 'color' => '#ffffff'])->assertForbidden();
        $this->assertSame('#624432', $brand->fresh()->color);
    }

    public function test_next_month_is_shared_and_rolls_over_the_year_with_holiday_data(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        ContentPlan::factory()->for($brand)->create(['posting_date' => '2027-01-20', 'headline' => 'Owned January plan']);
        ContentPlan::factory()->create(['posting_date' => '2027-01-20', 'headline' => 'Private January plan']);
        $response = $this->actingAs($user)->get(route('brands.index', ['tab' => 'calendar', 'period' => '2026-12']))->assertOk();
        $this->assertSame('2027-01', $response['nextCalendarMonth']->format('Y-m'));
        $this->assertEqualsCanonicalizing(['Owned January plan', 'Private January plan'], $response['nextCalendarPlans']->pluck('headline')->all());
        $this->assertSame('Hari Natal', $response['calendarHolidays']['2026-12-25']);
        $this->assertSame('Tahun Baru Masehi', $response['calendarHolidays']['2027-01-01']);
        $response->assertSee('is-sunday', false)->assertSee('data-next-date="2027-01-20"', false);
    }

    public function test_unavailable_holiday_year_is_disclosed_and_last_supported_month_has_no_invalid_navigation(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('brands.index', ['tab' => 'calendar', 'period' => '2028-06']))->assertOk()->assertSee('Data libur nasional 2028 belum tersedia.');
        $response = $this->actingAs($user)->get(route('brands.index', ['tab' => 'calendar', 'period' => '2100-12']))->assertOk();
        $this->assertFalse($response['canShowNextMonth']);
        $this->assertCount(0, $response['nextCalendarPlans']);
    }

    public function test_simulation_is_repeatable_and_preserves_existing_workspaces(): void
    {
        Storage::fake('public');
        CarbonImmutable::setTestNow(CarbonImmutable::create(2026, 11, 21, 9, 0, 0, 'Asia/Jakarta'));
        $user = User::factory()->create(['email' => 'admin@imm.local']);
        $existing = Brand::factory()->for($user)->create(['name' => 'Existing brand', 'color' => '#112233', 'logo_path' => 'keep-existing.png']);
        $plan = ContentPlan::factory()->for($existing)->create(['headline' => 'Keep my planner']);
        $this->seed(PlannerSimulationSeeder::class);
        $this->seed(PlannerSimulationSeeder::class);
        $demo = $user->brands()->where('slug', 'like', 'demo-%')->get();
        $this->assertCount(10, $demo);
        $this->assertCount(0, $demo->pluck('color')->filter());
        $this->assertSame(10, $demo->pluck('logo_path')->filter()->unique()->count());
        foreach ($demo as $brand) {
            Storage::disk('public')->assertExists($brand->logo_path);
            $this->assertSame(15, $brand->contentPlans()->forMonth(2026, 11)->count());
            $this->assertSame(15, $brand->contentPlans()->forMonth(2026, 12)->count());
        }
        $this->assertDatabaseHas('content_plans', ['id' => $plan->id, 'headline' => 'Keep my planner']);
        $this->assertSame('#112233', $existing->fresh()->color);
        $this->assertSame('keep-existing.png', $existing->fresh()->logo_path);
        $this->assertCount(10, Storage::disk('public')->allFiles());
        $this->assertSame(301, ContentPlan::count());
    }
}
