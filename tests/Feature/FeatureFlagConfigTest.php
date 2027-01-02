<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Flags must come from config: env() returns null once config is cached, which
 * every deployment does.
 */
class FeatureFlagConfigTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function flags(): array
    {
        return [
            'flash cards' => ['flash-cards'],
            'mage upgrade' => ['mage-upgrade'],
            'insight conversations' => ['insight_conversations'],
        ];
    }

    #[DataProvider('flags')]
    public function test_flag_follows_config_in_production(string $flag): void
    {
        $this->app['env'] = 'production';
        $key = 'features.'.str_replace('-', '_', $flag);

        config([$key => true]);
        $this->assertTrue(Feature::for(User::factory()->create())->active($flag));

        config([$key => false]);
        $this->assertFalse(Feature::for(User::factory()->create())->active($flag));
    }
}
