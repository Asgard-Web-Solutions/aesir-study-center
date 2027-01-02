<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Laravel\Pennant\Feature;
use Rahul900day\Captcha\Facades\Captcha;
use Tests\TestCase;

class RegistrationProtectionTest extends TestCase
{
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New Acolyte',
            'email' => 'new-acolyte@gmail.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $overrides);
    }

    public function test_captcha_flag_defaults_on_in_production_and_off_in_testing(): void
    {
        $load = function (string $env): bool {
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $env;
            putenv("APP_ENV=$env");

            return (include base_path('config/features.php'))['captcha'];
        };

        try {
            unset($_ENV['FEATURE_FLAG_CAPTCHA'], $_SERVER['FEATURE_FLAG_CAPTCHA']);
            putenv('FEATURE_FLAG_CAPTCHA');
            \Illuminate\Support\Env::getRepository()->clear('FEATURE_FLAG_CAPTCHA');

            $this->assertTrue($load('production'));
            $this->assertFalse($load('testing'));
        } finally {
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
            putenv('APP_ENV=testing');
        }
    }

    public function test_registration_requires_captcha_when_flag_is_on(): void
    {
        Feature::activate('captcha');
        Captcha::fake(true);

        $this->post('/register', $this->payload())->assertSessionHasErrors('fake-response');
        $this->assertDatabaseCount('users', 0);

        $this->post('/register', $this->payload(['fake-response' => 'pass']))->assertRedirect();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_failed_captcha_verification_rejects_registration(): void
    {
        Feature::activate('captcha');
        Captcha::fake(false);

        $this->post('/register', $this->payload(['fake-response' => 'bad']))->assertSessionHasErrors('fake-response');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_captcha_not_required_when_flag_is_off(): void
    {
        Feature::deactivate('captcha');

        $this->post('/register', $this->payload())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_filled_honeypot_is_rejected(): void
    {
        Feature::deactivate('captcha');

        $this->post('/register', $this->payload(['website_url' => 'http://spam.example']))
            ->assertSessionHasErrors(['website_url' => 'We could not process your registration. Please try again.']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_register_form_contains_empty_honeypot_field(): void
    {
        Feature::deactivate('captcha');

        $this->get('/register')->assertOk()->assertSee('name="website_url"', false);
    }

    public function test_register_page_renders_turnstile_only_when_flag_on(): void
    {
        config(['captcha.sitekey' => 'site', 'captcha.secret' => 'secret']);

        Feature::activate('captcha');
        $this->get('/register')->assertOk()->assertSee('cf-turnstile', false);

        Feature::deactivate('captcha');
        $this->get('/register')->assertOk()->assertDontSee('cf-turnstile', false);
    }

    public function test_missing_captcha_keys_are_logged_when_flag_on(): void
    {
        config(['captcha.sitekey' => '', 'captcha.secret' => '']);
        Log::spy();

        Feature::activate('captcha');
        $this->get('/register')->assertOk();

        Log::shouldHaveReceived('error')->once();
    }

    public function test_no_error_logged_when_keys_set_or_flag_off(): void
    {
        Log::spy();

        Feature::deactivate('captcha');
        $this->get('/register')->assertOk();

        config(['captcha.sitekey' => 'site', 'captcha.secret' => 'secret']);
        Feature::activate('captcha');
        $this->get('/register')->assertOk();

        Log::shouldNotHaveReceived('error');
    }

    public function test_registration_is_rate_limited_per_ip(): void
    {
        Feature::deactivate('captcha');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/register', $this->payload(['website_url' => 'x']))->assertStatus(302);
        }

        $this->post('/register', $this->payload())->assertStatus(429);
        $this->assertSame(0, User::count());

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->post('/register', $this->payload())
            ->assertStatus(302);
        $this->assertSame(1, User::count());
    }
}
