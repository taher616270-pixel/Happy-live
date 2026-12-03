<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The client_ip of the engine mint under the proxy configurations a deployment can have (TRUSTED_PROXIES variants). */
class StreamTokenClientIpDeploymentShapesTest extends TestCase
{
    use DatabaseTransactions;

    private const CF = '173.245.48.0/20,103.21.244.0/22,103.22.200.0/22,103.31.4.0/22,141.101.64.0/18,108.162.192.0/18,190.93.240.0/20,188.114.96.0/20,197.234.240.0/22,198.41.128.0/17,162.158.0.0/15,104.16.0.0/13,104.24.0.0/14,172.64.0.0/13,131.0.72.0/22';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        \Modules\VoiceRooms\Services\StreamSettings::set('app_id', 'qa-app');
        \Modules\VoiceRooms\Services\StreamSettings::set('server_secret', 'qa-secret');
        \Modules\VoiceRooms\Services\StreamSettings::set('base_url', 'https://engine.qa.invalid/api/v1');
        Cache::flush();
        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs(User::factory()->create()->fresh());
    }

    private function trusted(string|array|null $proxies): void
    {
        config(['trustedproxy.proxies' => $proxies]);
    }

    private function sent(array $server, array $headers = [], array $body = []): ?string
    {
        $this->withServerVariables($server)->withHeaders($headers)
            ->postJson('api/stream/token', array_merge(['room_name' => 'y-ip-' . uniqid(), 'service' => 'rooms'], $body))->assertOk();
        $out = null;
        Http::assertSent(function ($r) use (&$out) {
            if (! str_ends_with($r->url(), '/token')) {
                return false;
            }
            $out = $r->data()['client_ip'] ?? null;

            return true;
        });

        return $out;
    }

    public function test_default_trust_forged_headers_from_a_public_peer_are_ignored(): void
    {
        $this->assertSame('102.89.1.50', $this->sent(['REMOTE_ADDR' => '102.89.1.50'], ['X-Forwarded-For' => '8.8.8.8']));
        $this->assertSame('102.89.1.50', $this->sent(['REMOTE_ADDR' => '102.89.1.50'], ['X-Forwarded-For' => '8.8.8.8, 1.1.1.1', 'X-Forwarded-Host' => 'evil', 'X-Real-IP' => '8.8.8.8', 'CF-Connecting-IP' => '8.8.8.8', 'True-Client-IP' => '8.8.8.8', 'Forwarded' => 'for=8.8.8.8']));
    }

    public function test_cloudflare_listed_gives_the_user_and_ignores_a_forged_left_entry(): void
    {
        $this->trusted(array_map('trim', explode(',', self::CF)));
        $this->assertSame('41.238.5.77', $this->sent(['REMOTE_ADDR' => '173.245.48.1'], ['X-Forwarded-For' => '8.8.8.8, 41.238.5.77']));
        $this->assertSame('102.89.1.50', $this->sent(['REMOTE_ADDR' => '102.89.1.50'], ['X-Forwarded-For' => '8.8.8.8']));
    }

    public function test_cloudflare_then_private_lb_needs_both_listed(): void
    {
        $this->trusted(array_map('trim', explode(',', self::CF)));
        $only = $this->sent(['REMOTE_ADDR' => '10.0.0.5'], ['X-Forwarded-For' => '41.238.5.77, 173.245.48.1']);
        $this->trusted(array_merge(array_map('trim', explode(',', self::CF)), ['10.0.0.0/8']));
        $both = $this->sent(['REMOTE_ADDR' => '10.0.0.5'], ['X-Forwarded-For' => '41.238.5.77, 173.245.48.1']);
        $this->assertSame('41.238.5.77', $both);
        $this->assertNull($only, 'a CF-only list replaces the private default: the LB peer is untrusted and nothing useful is sent');
    }

    public function test_mapped_ipv6_private_peer_is_not_sent(): void
    {
        foreach (['::ffff:10.0.0.5', '::ffff:127.0.0.1', '::ffff:192.168.1.9'] as $peer) {
            $got = $this->sent(['REMOTE_ADDR' => $peer]);
            $this->assertNull($got, "$peer is a private/loopback address in mapped form");
        }
    }

    public function test_cgnat_and_special_use_ranges_are_not_sent(): void
    {
        foreach (['100.64.0.1', '198.18.0.1', '192.0.0.1', '224.0.0.1'] as $peer) {
            $got = $this->sent(['REMOTE_ADDR' => $peer]);
            $this->assertNull($got, "$peer is not a user address");
        }
    }

    public function test_body_and_headers_named_client_ip_never_reach_the_engine(): void
    {
        $this->assertNull($this->sent(['REMOTE_ADDR' => '127.0.0.1'], ['client_ip' => '8.8.4.4', 'X-Client-IP' => '8.8.4.4'], ['client_ip' => '8.8.4.4', 'clientIp' => '8.8.4.4', 'ip' => '8.8.4.4', 'extra' => ['client_ip' => '8.8.4.4']]));
    }

    public function test_a_trust_everyone_proxy_list_sends_no_address_at_all(): void
    {
        foreach (['*', '0.0.0.0/0', '::/0', ['10.0.0.0/8', '0.0.0.0/0']] as $list) {
            $this->trusted($list);
            $this->assertNull(
                $this->sent(['REMOTE_ADDR' => '102.89.1.50'], ['X-Forwarded-For' => '8.8.8.8']),
                'With every peer trusted X-Forwarded-For is chosen by the caller: ' . json_encode($list)
            );
        }
    }

    public function test_a_mapped_ipv6_public_peer_is_sent_as_ipv4(): void
    {
        $this->assertSame('41.238.5.77', $this->sent(['REMOTE_ADDR' => '::ffff:41.238.5.77']));
    }
}
