<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * request()->ip() is what every limit, ban, log and IP row keys on (the login throttles among them). The app
 * trusted '*': whichever peer connected, the X-Forwarded-For it brought was believed. Now only private and loopback
 * peers - the reverse proxy on the same host or network - may say who the client is (config/trustedproxy.php),
 * and TRUSTED_PROXIES widens that for a deployment behind a proxy with a public address.
 */
class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/zz-who-am-i', fn (\Illuminate\Http\Request $r) => response()->json(['ip' => $r->ip(), 'ips' => $r->ips()]));
    }

    private function seenAs(string $peer, ?string $forwardedFor): string
    {
        $headers = $forwardedFor === null ? [] : ['X-Forwarded-For' => $forwardedFor];

        return $this->withServerVariables(['REMOTE_ADDR' => $peer])->get('/zz-who-am-i', $headers)->json('ip');
    }

    public function test_a_client_that_reaches_the_app_directly_cannot_choose_its_address(): void
    {
        $this->assertSame('203.0.113.9', $this->seenAs('203.0.113.9', '6.6.6.6'));
        $this->assertSame('203.0.113.9', $this->seenAs('203.0.113.9', '6.6.6.6, 7.7.7.7'));

        // fifteen guesses, fifteen made-up addresses: still one client
        $seen = [];
        for ($i = 1; $i <= 15; $i++) {
            $seen[] = $this->seenAs('203.0.113.9', "10.9.8.{$i}");
        }
        $this->assertSame(['203.0.113.9'], array_values(array_unique($seen)));

        $this->assertSame('2001:db8::5', $this->seenAs('2001:db8::5', '6.6.6.6'));
    }
}
