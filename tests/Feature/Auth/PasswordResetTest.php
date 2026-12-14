<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_request_a_reset_and_use_the_token_only_once(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->get(route('password.request'))->assertOk();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });
        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))->assertOk();
        $payload = ['email' => $user->email, 'token' => $token, 'password' => 'Qa-new-password-2026!', 'password_confirmation' => 'Qa-new-password-2026!'];
        $other = User::factory()->create();
        foreach ([$user, $other] as $account) {
            DB::table('sessions')->insert(['id' => 'fixture-'.$account->id, 'user_id' => $account->id, 'payload' => 'test', 'last_activity' => time()]);
        }
        $remember = $user->getRememberToken();
        $this->post(route('password.update'), $payload)->assertRedirect(route('login'))->assertSessionHasNoErrors();
        $this->assertNotSame($remember, $user->fresh()->getRememberToken());
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $other->id]);
        $this->assertTrue(Hash::check($payload['password'], $user->fresh()->password));
        $this->post(route('password.update'), $payload)->assertSessionHasErrors('email');
    }

    public function test_invalid_reset_token_does_not_change_the_password(): void
    {
        $user = User::factory()->create();
        $originalHash = $user->password;
        $this->post(route('password.update'), ['email' => $user->email, 'token' => 'invalid-token',
            'password' => 'Qa-new-password-2026!', 'password_confirmation' => 'Qa-new-password-2026!'])
            ->assertSessionHasErrors('email')->assertSessionHas('_old_input', ['email' => $user->email]);
        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_expired_token_and_validation_failure_only_flash_email(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $this->travel(2)->hours();
        $payload = ['token' => $token, 'email' => $user->email, 'password' => 'Synthetic-test-99', 'password_confirmation' => 'Synthetic-test-99'];
        $this->post(route('password.update'), $payload)->assertSessionHasErrors('email')
            ->assertSessionHas('_old_input', ['email' => $user->email]);
        $this->post(route('password.update'), ['password_confirmation' => 'mismatch', ...array_diff_key($payload, ['password_confirmation' => true])])
            ->assertSessionHasErrors('password')->assertSessionHas('_old_input', ['email' => $user->email]);
    }

    public function test_reset_requests_are_throttled(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasErrors('email');
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }
}
