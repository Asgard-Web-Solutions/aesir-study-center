<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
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
            ->assertSessionHasErrors('website_url');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_register_form_contains_empty_honeypot_field(): void
    {
        Feature::deactivate('captcha');

        $this->get('/register')->assertOk()->assertSee('name="website_url"', false);
    }

    public function test_registration_is_rate_limited_per_ip(): void
    {
        Feature::deactivate('captcha');
        RateLimiter::clear('127.0.0.1');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/register', $this->payload(['website_url' => 'x']))->assertStatus(302);
        }

        $this->post('/register', $this->payload())->assertStatus(429);
        $this->assertSame(0, User::count());
    }
}
