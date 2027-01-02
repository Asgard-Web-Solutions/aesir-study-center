<?php

namespace App\Providers;

use App\Models\User;
use Laravel\Pennant\Feature;
use Laravel\Pulse\Facades\Pulse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/profile/exams';

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

        Gate::define('isAdmin', function (User $user) {
            return $user->isAdmin;
        });

        Gate::define('viewPulse', function (User $user) {
            return $user->isAdmin;
        });

        Pulse::user(fn ($user) => [
            'name' => $user->name,
            'extra' => $user->email,
            'avatar' => $user->gravatarUrl(),
        ]);

        // Read flags from config, never env(): env() returns null once config is cached.
        Feature::define('flash-cards', fn () => (bool) config('features.flash_cards'));

        Feature::define('profile-test-manager', function () {
            if (app()->environment(['local', 'testing'])) {
                return true;
            }

            if (env('FEATURE_FLAG_PROFILE_TEST_MANAGER')) {
                return true;
            }

            return false;
        });

        Feature::define('mage-upgrade', fn () => (bool) config('features.mage_upgrade'));

        // On by default outside local/testing (see config/features.php); tests toggle it with Feature::activate/deactivate.
        Feature::define('captcha', fn () => (bool) config('features.captcha'));

        Feature::define('email_verification', function () {
            if (app()->environment(['local', 'testing'])) {
                return false;
            }

            if (env('FEATURE_FLAG_EMAIL_VERIFICATION')) {
                return true;
            }

            return false;
        });

        Feature::define('insight_conversations', fn () => (bool) config('features.insight_conversations'));
    }
}
