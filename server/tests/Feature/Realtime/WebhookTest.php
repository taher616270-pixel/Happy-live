<?php

declare(strict_types=1);

namespace Tests\Feature\Realtime;

use App\Events\Realtime\RealtimeChannelOccupied;
use App\Events\Realtime\RealtimeChannelVacated;
use App\Events\Realtime\RealtimeClientEvent;
use App\Events\Realtime\RealtimeMemberAdded;
use App\Events\Realtime\RealtimeMemberRemoved;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pusher\PusherCrypto;
use Tests\TestCase;

/**
 * POST /api/realtime/webhook: Pusher's webhooks become general Laravel events, but only when the key and the HMAC signature of the raw body are ours.
 */
final class WebhookTest extends TestCase
{
    use DatabaseTransactions;

    private const URL = '/api/realtime/webhook';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        foreach (['pusher_app_id', 'pusher_key', 'pusher_secret', 'pusher_cluster', 'pusher_encryption_master_key'] as $row) {
            (new SettingsService())->set($row, '');
        }
        config([
            'broadcasting.connections.pusher.key' => 'qa-key', 'broadcasting.connections.pusher.secret' => 'qa-secret',
            'broadcasting.connections.pusher.app_id' => '1', 'broadcasting.connections.pusher.cluster' => 'eu',
            'broadcasting.connections.pusher.encryption_master_key_base64' => '',
        ]);
    }

    /** @param list<array<string,mixed>> $events */
    private function body(array $events): string
    {
        return json_encode(['time_ms' => 1700000000123, 'events' => $events], JSON_THROW_ON_ERROR);
    }

    private function sendHook(string $body, ?string $key = 'qa-key', ?string $signature = null)
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($key !== null) {
            $server['HTTP_X_PUSHER_KEY'] = $key;
        }
        $signature ??= hash_hmac('sha256', $body, 'qa-secret');
        if ($signature !== '') {
            $server['HTTP_X_PUSHER_SIGNATURE'] = $signature;
        }

        return $this->call('POST', self::URL, [], [], [], $server, $body);
    }

    private function fakeAll(): void
    {
        Event::fake([RealtimeChannelOccupied::class, RealtimeChannelVacated::class, RealtimeMemberAdded::class, RealtimeMemberRemoved::class, RealtimeClientEvent::class]);
    }

    public function test_every_known_webhook_becomes_its_own_event(): void
    {
        $this->fakeAll();
        $body = $this->body([
            ['name' => 'channel_occupied', 'channel' => 'topic.1'],
            ['name' => 'channel_vacated', 'channel' => 'topic.1'],
            ['name' => 'member_added', 'channel' => 'presence-topic.1', 'user_id' => '12'],
            ['name' => 'member_removed', 'channel' => 'presence-topic.1', 'user_id' => '12'],
            ['name' => 'client_event', 'channel' => 'private-topic.1', 'event' => 'client-typing', 'data' => '{"a":1}', 'socket_id' => '1.2'],
            ['name' => 'client_event', 'channel' => 'presence-topic.1', 'event' => 'client-x', 'data' => 'plain', 'socket_id' => '3.4', 'user_id' => '12'],
        ]);

        $this->sendHook($body)->assertOk();

        Event::assertDispatched(RealtimeChannelOccupied::class, fn ($e) => $e->channel === 'topic.1' && $e->timeMs === 1700000000123);
        Event::assertDispatched(RealtimeChannelVacated::class, fn ($e) => $e->channel === 'topic.1');
        Event::assertDispatched(RealtimeMemberAdded::class, fn ($e) => $e->channel === 'presence-topic.1' && $e->userId === '12');
        Event::assertDispatched(RealtimeMemberRemoved::class, fn ($e) => $e->userId === '12');
        Event::assertDispatched(RealtimeClientEvent::class, fn ($e) => $e->event === 'client-typing' && $e->data === '{"a":1}' && $e->socketId === '1.2' && $e->userId === null);
        Event::assertDispatched(RealtimeClientEvent::class, fn ($e) => $e->userId === '12' && $e->data === 'plain');
        Event::assertDispatchedTimes(RealtimeClientEvent::class, 2);
    }

    public function test_a_wrong_signature_key_or_a_missing_header_is_401_and_dispatches_nothing(): void
    {
        $this->fakeAll();
        $body = $this->body([['name' => 'channel_occupied', 'channel' => 'topic.1']]);

        $this->sendHook($body, 'qa-key', hash_hmac('sha256', $body, 'another-secret'))->assertStatus(401);
        $this->sendHook($body, 'other-key')->assertStatus(401);
        $this->sendHook($body, null)->assertStatus(401);
        $this->sendHook($body, 'qa-key', '')->assertStatus(401);
        // a signature of another body (the body was changed on the way)
        $this->sendHook($body, 'qa-key', hash_hmac('sha256', $this->body([]), 'qa-secret'))->assertStatus(401);

        Event::assertNotDispatched(RealtimeChannelOccupied::class);
    }

    public function test_without_keys_it_answers_503(): void
    {
        config([
            'broadcasting.connections.pusher.key' => '', 'broadcasting.connections.pusher.secret' => '',
            'broadcasting.connections.pusher.app_id' => '', 'broadcasting.connections.pusher.cluster' => '',
        ]);

        $this->sendHook($this->body([]), '')->assertStatus(503);
    }

    public function test_kinds_the_base_does_not_know_and_malformed_events_are_left_out(): void
    {
        $this->fakeAll();
        $body = $this->body([
            ['name' => 'cache_miss', 'channel' => 'cache-x'],
            ['name' => 'subscription_count', 'channel' => 'topic.1', 'subscription_count' => 3],
            ['name' => 'member_added', 'channel' => 'presence-topic.1'],
            ['name' => 'channel_occupied'],
            ['name' => 'client_event', 'channel' => 'private-a', 'event' => 'client-x'],
            ['name' => 'channel_vacated', 'channel' => 'topic.2'],
        ]);

        $this->sendHook($body)->assertOk();

        Event::assertDispatchedTimes(RealtimeChannelVacated::class, 1);
        Event::assertNotDispatched(RealtimeChannelOccupied::class);
        Event::assertNotDispatched(RealtimeMemberAdded::class);
        Event::assertNotDispatched(RealtimeClientEvent::class);
    }

    public function test_a_listener_that_throws_does_not_stop_the_next_event_or_the_answer(): void
    {
        $seen = [];
        Event::listen(RealtimeChannelOccupied::class, function () {
            throw new \RuntimeException('a feature bug');
        });
        Event::listen(RealtimeChannelVacated::class, function (RealtimeChannelVacated $e) use (&$seen) {
            $seen[] = $e->channel;
        });
        $body = $this->body([['name' => 'channel_occupied', 'channel' => 'a'], ['name' => 'channel_vacated', 'channel' => 'b']]);

        $this->sendHook($body)->assertOk();

        $this->assertSame(['b'], $seen);
    }

    public function test_a_body_that_is_not_json_with_a_good_signature_is_400(): void
    {
        $this->sendHook('not json at all')->assertStatus(400);
        $this->sendHook('{"time_ms":1}')->assertStatus(400);
    }

    public function test_a_client_event_of_an_encrypted_channel_arrives_decrypted(): void
    {
        $key = base64_encode(str_repeat('k', 32));
        (new SettingsService())->set('pusher_encryption_master_key', $key);
        Cache::flush();
        $this->fakeAll();
        $channel = 'private-encrypted-chat.5';
        $data = (new PusherCrypto(base64_decode($key)))->encrypt_payload($channel, json_encode(['text' => 'hello']));
        $body = $this->body([['name' => 'client_event', 'channel' => $channel, 'event' => 'client-msg', 'data' => $data, 'socket_id' => '9.9']]);

        $this->sendHook($body)->assertOk();

        Event::assertDispatched(RealtimeClientEvent::class, fn ($e) => $e->channel === $channel && json_decode($e->data, true) === ['text' => 'hello']);
    }
}
