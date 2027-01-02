<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const SENT_MESSAGE = 'If that email has an account, a reset link is on its way.';

    public function test_reset_pages_are_titled_reset_password(): void
    {
        foreach ([route('password.request'), route('password.reset', 'some-token')] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('>Reset Password</h2>', false)
                ->assertDontSee('Register Account');
        }
    }

    public function test_requesting_a_reset_link_shows_a_status_message(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->from(route('password.request'))
            ->followingRedirects()
            ->post(route('password.email'), ['email' => $user->email])
            ->assertOk()
            ->assertSee(self::SENT_MESSAGE);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_throttled_request_shows_its_message(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email]);

        $this->from(route('password.request'))
            ->followingRedirects()
            ->post(route('password.email'), ['email' => $user->email])
            ->assertOk()
            ->assertSee(__('passwords.throttled'))
            ->assertDontSee(self::SENT_MESSAGE);

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    public function test_unknown_email_gets_the_same_responses_as_a_known_one(): void
    {
        Notification::fake();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('success', self::SENT_MESSAGE)
            ->assertSessionHasNoErrors();

        $this->post(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertSessionHasErrors(['email' => __('passwords.throttled')]);

        Notification::assertNothingSent();
    }

    public function test_reset_with_an_unknown_email_reports_an_invalid_token(): void
    {
        $this->post(route('password.update'), [
            'token' => 'some-token',
            'email' => 'nobody@example.com',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertSessionHasErrors(['email' => __('passwords.token')]);
    }
}
