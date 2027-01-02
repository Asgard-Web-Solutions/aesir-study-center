<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationFlagTest extends TestCase
{
    use RefreshDatabase;

    /** The flag is read when the routes load, so load them again with it set. */
    private function loadRoutesWithVerification(bool $on): void
    {
        config(['features.email_verification' => $on]);
        Route::middleware('web')->group(base_path('routes/web.php'));
        Route::getRoutes()->refreshNameLookups();
    }

    public function test_unverified_user_is_asked_to_verify_when_the_flag_is_on(): void
    {
        $this->loadRoutesWithVerification(true);

        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('profile.exams'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_verified_user_is_not_interrupted_when_the_flag_is_on(): void
    {
        $this->loadRoutesWithVerification(true);

        $this->actingAs(User::factory()->create())->get(route('profile.exams'))->assertOk();
    }

    public function test_unverified_user_is_not_interrupted_when_the_flag_is_off(): void
    {
        $this->loadRoutesWithVerification(false);

        $this->actingAs(User::factory()->unverified()->create())->get(route('profile.exams'))->assertOk();
    }

    public function test_unverified_user_can_request_a_new_email_and_verify(): void
    {
        Notification::fake();
        $this->loadRoutesWithVerification(true);
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get(route('verification.notice'))->assertOk();
        $this->actingAs($user)->post(route('verification.resend'))->assertRedirect();
        Notification::assertSentTo($user, VerifyEmail::class);

        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);
        $this->actingAs($user)->get($link)->assertRedirect();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->actingAs($user->fresh())->get(route('profile.exams'))->assertOk();
    }
}
