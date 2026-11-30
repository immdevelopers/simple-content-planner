<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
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
        $this->post(route('password.update'), $payload)->assertRedirect(route('login'))->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check($payload['password'], $user->fresh()->password));
        $this->post(route('password.update'), $payload)->assertSessionHasErrors('email');
    }

    public function test_invalid_reset_token_does_not_change_the_password(): void
    {
        $user = User::factory()->create();
        $originalHash = $user->password;
        $this->post(route('password.update'), ['email' => $user->email, 'token' => 'invalid-token',
            'password' => 'Qa-new-password-2026!', 'password_confirmation' => 'Qa-new-password-2026!'])
            ->assertSessionHasErrors('email');
        $this->assertSame($originalHash, $user->fresh()->password);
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
