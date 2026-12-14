<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_calendar_combines_all_members_brands_and_schedules(): void
    {
        $user = User::factory()->create();
        $first = Brand::factory()->for($user)->create(['logo_path' => 'brands/calendar-logo.png']);
        $second = Brand::factory()->for($user)->create();
        $other = Brand::factory()->create(['name' => 'Private other brand']);
        $firstPlan = ContentPlan::factory()->for($first)->create(['posting_date' => '2026-11-03', 'is_made' => true]);
        $secondPlan = ContentPlan::factory()->for($second)->create(['posting_date' => '2026-11-06', 'is_made' => false]);
        $sharedPlan = ContentPlan::factory()->for($other)->create(['posting_date' => '2026-11-03', 'posting_time' => '23:00', 'is_made' => false, 'headline' => 'Private other headline']);

        $response = $this->actingAs($user)->get(route('brands.index', ['tab' => 'calendar', 'period' => '2026-11']))
            ->assertOk()->assertSee('Private other brand')->assertSee('Private other headline');

        $this->assertEqualsCanonicalizing([$firstPlan->id, $secondPlan->id, $sharedPlan->id], $response['calendarPlans']->pluck('id')->all());
        $this->assertSame(['total' => 3, 'made' => 1, 'remaining' => 2], $response['calendarStats']);
        $this->assertSame($first->logoUrl(), $response['calendarPlans']->first()['brand_logo_url']);
        $this->assertNull($response['calendarPlans']->last()['brand_logo_url']);
        $response->assertSee('class="overview-event-avatar"', false)->assertSee('src="'.$first->logoUrl().'"', false);
    }

    public function test_calendar_includes_adjacent_visible_dates_but_counts_only_the_selected_month(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        foreach (['2026-10-25', '2026-10-26', '2026-11-01', '2026-11-30', '2026-12-06', '2026-12-07'] as $date) {
            ContentPlan::factory()->for($brand)->create(['posting_date' => $date, 'is_made' => false]);
        }

        $response = $this->actingAs($user)->get(route('brands.index', ['tab' => 'calendar', 'period' => '2026-11']))->assertOk();

        $this->assertSame(42, $response['calendarDays']->count());
        $this->assertSame('2026-10-26', $response['calendarDays']->first()['date']->toDateString());
        $this->assertSame('2026-12-06', $response['calendarDays']->last()['date']->toDateString());
        $this->assertSame(['2026-10-26', '2026-11-01', '2026-11-30', '2026-12-06'], $response['calendarPlans']->pluck('date')->all());
        $this->assertSame(['total' => 2, 'made' => 0, 'remaining' => 2], $response['calendarStats']);
    }

    public function test_empty_dashboard_and_invalid_months_fall_back_to_the_current_jakarta_month(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 00:30:00', 'Asia/Jakarta'));
        $user = User::factory()->create();

        foreach ([null, '2026-13', 'not-a-date', '1999-12', ['2026-11']] as $period) {
            $response = $this->actingAs($user)->get(route('brands.index', ['period' => $period]))->assertOk();
            $this->assertSame('2026-12', $response['calendarMonth']->format('Y-m'));
            $this->assertSame(['total' => 0, 'made' => 0, 'remaining' => 0], $response['calendarStats']);
            $this->assertCount(0, $response['calendarPlans']);
        }
    }

    public function test_custom_types_and_chronological_times_are_preserved(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        $brand->contentTypes()->create(['name' => 'Live Shopping', 'slug' => 'live-shopping', 'sort_order' => 10]);
        ContentPlan::factory()->for($brand)->create(['posting_date' => '2026-11-03', 'posting_time' => '18:30', 'type' => 'live-shopping']);
        ContentPlan::factory()->for($brand)->create(['posting_date' => '2026-11-03', 'posting_time' => '09:00']);

        $response = $this->actingAs($user)->get(route('brands.index', ['period' => '2026-11']))->assertOk();

        $this->assertSame(['09:00', '18:30'], $response['calendarPlans']->pluck('time')->all());
        $this->assertSame('Live Shopping', $response['calendarPlans']->last()['type']);
        $this->assertStringContainsString('year=2026', $response['calendarPlans']->last()['workspace_url']);
        $this->assertStringContainsString('month=11', $response['calendarPlans']->last()['workspace_url']);
    }

    public function test_calendar_json_cannot_be_terminated_by_a_content_headline(): void
    {
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        ContentPlan::factory()->for($brand)->create(['posting_date' => '2026-11-03', 'headline' => '</script><script>alert("xss")</script>']);

        $this->actingAs($user)->get(route('brands.index', ['tab' => 'calendar', 'period' => '2026-11']))
            ->assertOk()->assertDontSee('</script><script>alert', false)->assertSee('\\u003C', false);
    }

    public function test_studio_widgets_count_week_boundaries_and_keep_today_independent_of_the_selected_month(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        $user = User::factory()->create();
        $brand = Brand::factory()->for($user)->create();
        foreach (['2026-11-01', '2026-11-07', '2026-11-08', '2026-11-30'] as $date) {
            ContentPlan::factory()->for($brand)->create(['posting_date' => $date]);
        }
        $todayPlan = ContentPlan::factory()->for($brand)->create(['posting_date' => '2026-12-01', 'headline' => 'Today owned schedule']);
        ContentPlan::factory()->create(['posting_date' => '2026-12-01', 'headline' => 'Private today schedule']);

        $response = $this->actingAs($user)->get(route('brands.index', ['period' => '2026-11']))
            ->assertOk()->assertSee('Today owned schedule')->assertSee('Private today schedule');

        $this->assertSame([2, 1, 0, 0, 1], $response['studioWeeks']->pluck('count')->all());
        $this->assertSame(4, $response['studioPlans']->count());
        $this->assertEqualsCanonicalizing([$todayPlan->headline, 'Private today schedule'], $response['studioTodayPlans']->pluck('headline')->all());
    }

    public function test_drive_requests_do_not_load_either_calendar_month_and_calendar_keeps_leap_day(): void
    {
        $brand = Brand::factory()->create();
        $user = User::factory()->create(['role' => 'super_admin']);
        $leap = ContentPlan::factory()->for($brand)->create(['posting_date' => '2024-02-29', 'headline' => 'Last leap day']);
        $march = ContentPlan::factory()->for($brand)->create(['posting_date' => '2024-03-01', 'headline' => 'Next month boundary']);
        $this->actingAs($user)->get(route('brands.index', ['tab' => 'drive', 'period' => '2024-02']))
            ->assertOk()->assertDontSee('data-overview-data', false)
            ->assertViewHas('calendarPlans', fn ($plans) => $plans->isEmpty())
            ->assertViewHas('nextCalendarPlans', fn ($plans) => $plans->isEmpty());
        $this->get(route('brands.index', ['tab' => 'calendar', 'period' => '2024-02']))
            ->assertOk()->assertSee('data-overview-data', false)->assertSee($march->headline)
            ->assertViewHas('calendarStats', fn ($stats) => $stats['total'] === 1);
        $this->assertSame([$leap->id], $brand->contentPlans()->forMonth(2024, 2)->pluck('id')->all());
    }

    public function test_workspace_uses_the_studio_overview_before_team_handoff_is_enabled(): void
    {
        config(['team.enabled' => false]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'Asia/Jakarta'));
        $admin = User::factory()->create(['role' => 'super_admin']);
        $writer = User::factory()->create(['name' => 'Anggota produksi', 'role' => 'copywriter']);
        $brand = Brand::factory()->for($admin)->create();
        ContentPlan::factory()->for($brand)->create(['posting_date' => '2026-12-04', 'is_made' => true]);
        $upcoming = ContentPlan::factory()->for($brand)->create(['posting_date' => '2026-12-06', 'is_made' => false]);

        $this->actingAs($admin)->get(route('brands.index', ['summary' => 'mine']))
            ->assertOk()
            ->assertSee('id="summary-reel-title"', false)
            ->assertSee('aria-valuetext="1 dari 2 konten sudah dibuat"', false)
            ->assertSee('Personel workspace')
            ->assertSee('Anggota produksi')
            ->assertSee('data-detail-url="'.route('contents.detail', $upcoming).'"', false)
            ->assertDontSee('id="dashboard-space-tab"', false);

        $this->actingAs($writer)->get(route('brands.index'))
            ->assertOk()
            ->assertSee('id="summary-reel-title"', false)
            ->assertDontSee('Personel workspace');
    }
}
