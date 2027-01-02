<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use RuntimeException;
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

    /**
     * MySQL's collation treats an accented address as the same user, sqlite does
     * not. The responses must match an unknown address on both.
     */
    public function test_an_accented_variant_cannot_be_told_apart_from_an_unknown_email(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'victim@example.com']);

        if (DB::getDriverName() === 'mysql') {
            $this->assertTrue(User::where('email', 'vīctim@example.com')->exists());
        }

        $responses = fn (array $emails): array => array_map(function (string $email): array {
            $response = $this->postJson(route('password.email'), ['email' => $email]);

            return [$response->status(), $response->json()];
        }, $emails);

        $known = $responses(['victim@example.com', 'vīctim@example.com', 'víctim@example.com']);
        $unknown = $responses(['nobody@example.com', 'nōbody@example.com', 'nóbody@example.com']);

        $this->assertSame($unknown, $known);
        $this->assertSame([200, 200, 200], array_column($known, 0));
    }

    public function test_a_recent_token_without_a_rate_limit_still_reports_success(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        Password::createToken($user);

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('success', self::SENT_MESSAGE)
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_mail_failure_is_reported_and_looks_like_success(): void
    {
        Exceptions::fake();
        Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('Mail is down'));
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('success', self::SENT_MESSAGE)
            ->assertSessionHasNoErrors();

        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_json_requests_get_the_message_and_the_throttle_error(): void
    {
        $this->postJson(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertOk()
            ->assertExactJson(['message' => self::SENT_MESSAGE]);

        $this->postJson(route('password.email'), ['email' => 'NOBODY@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => __('passwords.throttled')]);

        $this->travel(61)->seconds();

        $this->postJson(route('password.email'), ['email' => 'nobody@example.com'])->assertOk();
    }

    public function test_requests_are_rate_limited_per_ip(): void
    {
        foreach (range(1, 6) as $attempt) {
            $this->postJson(route('password.email'), ['email' => "nobody{$attempt}@example.com"])->assertOk();
        }

        $this->postJson(route('password.email'), ['email' => 'another@example.com'])->assertTooManyRequests();
    }

    public function test_the_mailed_link_resets_the_password_once(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email]);
        $token = Notification::sent($user, ResetPassword::class)->sole()->token;

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertOk()
            ->assertSee('value="'.e($user->email).'"', false);

        $form = [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ];

        $this->post(route('password.update'), $form)->assertRedirect(AppServiceProvider::HOME);

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));

        $this->post(route('password.update'), $form)
            ->assertSessionHasErrors(['email' => __('passwords.token')]);
    }

    public function test_email_from_the_query_string_is_escaped_once(): void
    {
        $email = '"><script>alert(1)</script>&@example.com';

        $this->get(route('password.reset', ['token' => 'some-token', 'email' => $email]))
            ->assertOk()
            ->assertSee('value="'.e($email).'"', false)
            ->assertDontSee('<script>alert(1)', false);

        $this->get(route('password.reset', ['token' => 'some-token', 'email' => ['not-a-string']]))
            ->assertOk();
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
