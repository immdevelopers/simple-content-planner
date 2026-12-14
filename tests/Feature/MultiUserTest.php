<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MultiUserTest extends TestCase
{
    use RefreshDatabase;

    private function plannerPayload(): array
    {
        return ['posting_date' => '2026-11-25', 'type' => 'reels', 'headline' => 'Planner bersama', 'platforms' => ['instagram' => true, 'tiktok' => false]];
    }

    private function accountPayload(array $changes = []): array
    {
        return array_replace(['name' => 'Copywriter Baru', 'email' => 'writer@example.test', 'role' => 'copywriter', 'is_active' => true,
            'password' => 'PlannerTest2026!', 'password_confirmation' => 'PlannerTest2026!'], $changes);
    }

    public function test_every_role_can_see_all_brands_planners_and_private_media(): void
    {
        Storage::fake('public');
        config(['filesystems.media_disk' => 'public', 'filesystems.media_visibility' => 'private']);
        $brand = Brand::factory()->create(['name' => 'Brand tim bersama']);
        $plan = ContentPlan::factory()->for($brand)->create(['headline' => 'Semua dapat membaca', 'posting_date' => '2026-11-25']);
        Storage::disk('public')->put('shared.png', 'fixture');
        $image = $plan->images()->create(['file_path' => 'shared.png', 'original_name' => 'shared.png', 'mime_type' => 'image/png', 'file_size' => 7, 'sort_order' => 0]);
        foreach (array_keys(User::ROLES) as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('brands.index', ['tab' => 'calendar', 'period' => '2026-11']))->assertOk()->assertSee($brand->name)->assertSee($plan->headline)->assertSee('Pengaturan');
            $this->get(route('brands.workspace', $brand))->assertOk()->assertSee($plan->headline);
            $this->get(route('contents.preview', $plan))->assertOk();
            $this->get(route('contents.detail', $plan))->assertOk();
            $this->get(route('media.show', $image))->assertOk();
        }
    }

    public function test_copywriter_can_create_and_edit_any_brand_planner_but_not_admin_or_completion_actions(): void
    {
        $writer = User::factory()->create(['role' => 'copywriter']);
        $brand = Brand::factory()->create();
        $this->actingAs($writer)->post(route('contents.store', $brand), $this->plannerPayload())->assertSessionHasNoErrors();
        $plan = $brand->contentPlans()->firstOrFail();
        $this->put(route('contents.update', $plan), $this->plannerPayload() + ['is_made' => true])->assertSessionHasNoErrors();
        $this->assertFalse($plan->fresh()->is_made);
        $this->patch(route('contents.toggle-made', $plan))->assertForbidden();
        $this->delete(route('contents.destroy', $plan))->assertForbidden();
        $this->post(route('brands.store'), ['name' => 'Tidak diizinkan'])->assertForbidden();
        $this->put(route('brands.update', $brand), ['name' => 'Tidak diizinkan'])->assertForbidden();
        $this->delete(route('brands.destroy', $brand))->assertForbidden();
        $this->post(route('accounts.store'), $this->accountPayload(['role' => 'super_admin']))->assertForbidden();
        $this->get(route('brands.workspace', $brand))->assertOk()->assertSee('data-new-content', false)->assertDontSee('class="status-toggle', false)->assertDontSee('data-confirm="Hapus konten', false);
    }

    public function test_pic_can_only_change_completion_and_cannot_write_planners_or_manage_accounts(): void
    {
        $pic = User::factory()->create(['role' => 'pic']);
        $brand = Brand::factory()->create();
        $plan = ContentPlan::factory()->for($brand)->create(['is_made' => false]);
        $this->actingAs($pic)->patchJson(route('contents.toggle-made', $plan))->assertOk()->assertJson(['is_made' => true]);
        $this->patchJson(route('contents.toggle-made', $plan))->assertOk()->assertJson(['is_made' => false]);
        $this->post(route('contents.store', $brand), $this->plannerPayload())->assertForbidden();
        $this->put(route('contents.update', $plan), $this->plannerPayload())->assertForbidden();
        $this->delete(route('contents.destroy', $plan))->assertForbidden();
        $this->post(route('brands.store'), ['name' => 'Tidak diizinkan'])->assertForbidden();
        $this->put(route('brands.update', $brand), ['name' => 'Tidak diizinkan'])->assertForbidden();
        $this->delete(route('brands.destroy', $brand))->assertForbidden();
        $this->post(route('accounts.store'), $this->accountPayload())->assertForbidden();
        $this->put(route('accounts.update', $pic), $this->accountPayload(['role' => 'super_admin']))->assertForbidden();
        $this->get(route('brands.workspace', $brand))->assertOk()->assertDontSee('id="content-form"', false)->assertDontSee('data-new-content', false)->assertSee('class="status-toggle', false);
        $this->get(route('brands.index', ['tab' => 'settings']))->assertOk()->assertDontSee('id="account-form"', false)->assertDontSee('id="accounts-title"', false)->assertSee('Cam-Edit');
    }

    public function test_super_admin_creates_account_with_hashed_password_and_normalized_email(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(route('accounts.store'), $this->accountPayload(['email' => ' WRITER@EXAMPLE.TEST ']))
            ->assertRedirect(route('brands.index', ['tab' => 'settings']))->assertSessionHasNoErrors();
        $account = User::where('email', 'writer@example.test')->firstOrFail();
        $this->assertSame('copywriter', $account->role);
        $this->assertTrue($account->is_active);
        $this->assertTrue(Hash::check('PlannerTest2026!', $account->password));
        $this->assertNotSame('PlannerTest2026!', $account->password);
        $this->get(route('brands.index', ['tab' => 'settings']))->assertOk()->assertSee('Copywriter Baru')->assertDontSee($account->password, false);
    }

    public function test_account_validation_rejects_duplicate_email_unknown_role_and_never_flashes_password(): void
    {
        $admin = User::factory()->create(['email' => 'admin@example.test']);
        $response = $this->actingAs($admin)->followingRedirects()->from(route('brands.index', ['tab' => 'settings']))->post(route('accounts.store'), $this->accountPayload([
            'email' => 'ADMIN@EXAMPLE.TEST', 'role' => 'invented_role', 'password_confirmation' => 'different',
        ]))->assertOk();
        $response->assertSee('Akun belum dapat disimpan.')->assertDontSee('value="PlannerTest2026!"', false);
    }

    public function test_account_passwords_are_not_flashed_when_validation_fails(): void
    {
        $this->actingAs(User::factory()->create())->post(route('accounts.store'), $this->accountPayload(['role' => 'invalid']))
            ->assertSessionHasErrors('role')->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
    }

    public function test_role_change_revokes_sessions_and_keeps_existing_password_when_empty(): void
    {
        $admin = User::factory()->create();
        $account = User::factory()->create(['role' => 'copywriter']);
        $hash = $account->password;
        DB::table('sessions')->insert(['id' => 'session-to-revoke', 'user_id' => $account->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($admin)->put(route('accounts.update', $account), $this->accountPayload(['email' => $account->email, 'role' => 'pic', 'password' => null, 'password_confirmation' => null]))->assertSessionHasNoErrors();
        $this->assertSame('pic', $account->fresh()->role);
        $this->assertSame($hash, $account->fresh()->password);
        $this->assertDatabaseMissing('sessions', ['id' => 'session-to-revoke']);
        $this->actingAs($account->fresh())->post(route('contents.store', Brand::factory()->create()), $this->plannerPayload())->assertForbidden();
    }

    public function test_last_admin_and_self_demotion_are_protected(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->put(route('accounts.update', $admin), $this->accountPayload(['email' => $admin->email, 'role' => 'pic', 'is_active' => false]))
            ->assertSessionHasErrors('role');
        $this->assertTrue($admin->fresh()->isSuperAdmin());
        User::factory()->create();
        $this->put(route('accounts.update', $admin), $this->accountPayload(['email' => $admin->email, 'role' => 'copywriter']))->assertSessionHasErrors('role');
        $this->assertTrue($admin->fresh()->isSuperAdmin());
    }

    public function test_admin_can_deactivate_member_and_member_cannot_access_workspace(): void
    {
        $admin = User::factory()->create();
        $account = User::factory()->create(['role' => 'pic']);
        $this->actingAs($admin)->put(route('accounts.update', $account), $this->accountPayload(['email' => $account->email, 'role' => 'pic', 'is_active' => false, 'password' => null, 'password_confirmation' => null]))->assertSessionHasNoErrors();
        $this->assertFalse($account->fresh()->is_active);
        $this->actingAs($account->fresh())->get(route('brands.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_admin_password_change_revokes_tokens_and_own_change_requires_login_again(): void
    {
        $admin = User::factory()->create();
        DB::table('password_reset_tokens')->insert(['email' => $admin->email, 'token' => 'old-token', 'created_at' => now()]);
        $this->actingAs($admin)->put(route('accounts.update', $admin), $this->accountPayload(['email' => $admin->email, 'role' => 'super_admin']))
            ->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue(Hash::check('PlannerTest2026!', $admin->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $admin->email]);
    }

    public function test_accounts_without_explicit_roles_default_to_pic(): void
    {
        $account = User::create(['name' => 'Default User', 'email' => 'default@example.test', 'password' => 'TestPassword2026!', 'is_active' => true]);
        $this->assertSame('pic', $account->fresh()->role);
        $this->assertFalse($account->fresh()->isSuperAdmin());
    }

    public function test_other_admin_can_rename_brand_without_colliding_with_its_original_owners_slugs(): void
    {
        $owner = User::factory()->create();
        $brand = Brand::factory()->for($owner)->create(['name' => 'First', 'slug' => 'first']);
        Brand::factory()->for($owner)->create(['name' => 'Duplicate', 'slug' => 'duplicate']);
        $this->actingAs(User::factory()->create())->put(route('brands.update', $brand), ['name' => 'Duplicate'])->assertSessionHasNoErrors();
        $this->assertSame('duplicate-2', $brand->fresh()->slug);
        $this->assertSame($owner->id, $brand->fresh()->user_id);
    }

    public function test_created_member_can_log_in_with_case_insensitive_email(): void
    {
        $this->actingAs(User::factory()->create())->post(route('accounts.store'), $this->accountPayload())->assertSessionHasNoErrors();
        $member = User::where('email', 'writer@example.test')->firstOrFail();
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => 'WRITER@EXAMPLE.TEST', 'password' => 'PlannerTest2026!'])->assertSessionHasNoErrors()->assertRedirect(route('brands.index'));
        $this->assertAuthenticatedAs($member);
    }

    public function test_account_search_pagination_and_invalid_edit_keep_the_correct_context(): void
    {
        $admin = User::factory()->create(['email' => 'admin@example.test']);
        User::factory()->count(13)->create(['role' => 'pic']);
        $member = User::factory()->create(['name' => 'Find This Writer', 'role' => 'copywriter']);
        $response = $this->actingAs($admin)->get(route('brands.index', ['tab' => 'settings', 'account_q' => 'Find This Writer']))->assertOk();
        $this->assertSame(1, $response['accounts']->total());
        $response = $this->get(route('brands.index', ['tab' => 'settings', 'accounts_page' => 2]))->assertOk();
        $this->assertSame(2, $response['accounts']->currentPage());
        $this->assertSame(15, $response['accounts']->total());
        $this->followingRedirects()->put(route('accounts.update', $member), $this->accountPayload(['email' => $admin->email, 'password' => null, 'password_confirmation' => null]))
            ->assertOk()->assertSee('Akun belum dapat disimpan.')->assertSee('data-draft-context="account-'.$member->id.'"', false)->assertSee('action="'.route('accounts.update', $member).'"', false);
    }

    public function test_overlong_ascii_and_multibyte_passwords_are_rejected_before_hashing(): void
    {
        $admin = User::factory()->create();
        foreach ([str_repeat('a', 73).'1', str_repeat('é', 40).'1'] as $password) {
            $this->actingAs($admin)->postJson(route('accounts.store'), $this->accountPayload(['password' => $password, 'password_confirmation' => $password]))
                ->assertUnprocessable()->assertJsonValidationErrors('password');
        }
        $this->assertDatabaseCount('users', 1);
    }
}
