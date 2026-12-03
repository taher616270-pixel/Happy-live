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

/**
 * The engine places a room on a media node by the address of whoever asked for the
 * token. We ask, so it saw our own server (a Pakistani user on an Indian install
 * opened rooms in India). The engine's `client_ip` body field carries the handset's
 * address; it honours it for server-authenticated mints, public addresses only.
 *
 * The address is request()->ip() (TrustProxies), never the body.
 */
class StreamTokenClientIpTest extends TestCase
{
    use DatabaseTransactions;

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

    private function mintedBody(array $server = [], array $headers = [], array $body = []): array
    {
        $this->withServerVariables($server)->withHeaders($headers)
            ->postJson('api/stream/token', array_merge([
                'room_name' => 'qa-ip-' . uniqid(),
                'service'   => 'rooms',
            ], $body))
            ->assertOk();

        $sent = [];
        Http::assertSent(function ($request) use (&$sent) {
            if (! str_ends_with($request->url(), '/token')) {
                return false;
            }
            $sent = $request->data();

            return true;
        });

        return $sent;
    }

    public function test_the_handset_address_behind_the_proxy_reaches_the_engine(): void
    {
        // Peer is the private-network reverse proxy; it appended the real client.
        $body = $this->mintedBody(
            ['REMOTE_ADDR' => '10.0.0.5'],
            ['X-Forwarded-For' => '41.238.5.77']
        );

        $this->assertSame('41.238.5.77', $body['client_ip'] ?? null);
    }

    public function test_a_forged_left_hand_forwarded_entry_does_not_win_behind_the_proxy(): void
    {
        $body = $this->mintedBody(
            ['REMOTE_ADDR' => '10.0.0.5'],
            ['X-Forwarded-For' => '8.8.8.8, 41.238.5.77']
        );

        $this->assertSame('41.238.5.77', $body['client_ip'] ?? null);
    }

    public function test_a_direct_caller_cannot_choose_its_address_with_the_header(): void
    {
        $body = $this->mintedBody(
            ['REMOTE_ADDR' => '102.89.1.50'],
            ['X-Forwarded-For' => '8.8.8.8']
        );

        $this->assertSame('102.89.1.50', $body['client_ip'] ?? null);
    }

    public function test_a_body_client_ip_is_ignored(): void
    {
        $body = $this->mintedBody(
            ['REMOTE_ADDR' => '102.89.1.50'],
            [],
            ['client_ip' => '8.8.4.4']
        );

        $this->assertSame('102.89.1.50', $body['client_ip'] ?? null);
    }

    public function test_no_public_address_sends_no_field(): void
    {
        foreach (['127.0.0.1', '10.1.2.3', '192.168.1.9'] as $peer) {
            $body = $this->mintedBody(['REMOTE_ADDR' => $peer]);

            $this->assertArrayNotHasKey('client_ip', $body, "Private peer {$peer} must not be sent.");
        }
    }

    public function test_the_mint_still_works_without_an_address(): void
    {
        $body = $this->mintedBody(['REMOTE_ADDR' => '127.0.0.1']);

        $this->assertArrayHasKey('identity', $body);
        $this->assertArrayHasKey('room_name', $body);
    }
}
