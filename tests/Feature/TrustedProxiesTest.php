<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    public function test_forwarded_headers_from_any_proxy_are_trusted(): void
    {
        $this->app['router']->get('/__proxy-probe', fn (Request $request) => response()->json([
            'secure' => $request->isSecure(),
            'ip' => $request->ip(),
            'host' => $request->getHost(),
        ]));

        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])
            ->withHeaders([
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-For' => '203.0.113.9',
                'X-Forwarded-Host' => 'acolyte.academy',
            ])
            ->get('/__proxy-probe');

        $response->assertOk()->assertJson([
            'secure' => true,
            'ip' => '203.0.113.9',
            'host' => 'acolyte.academy',
        ]);
    }

    public function test_sessions_table_exists_for_the_database_session_driver(): void
    {
        $this->assertTrue(\Schema::hasTable('sessions'));
        $this->assertTrue(\Schema::hasTable('cache'));
    }
}
