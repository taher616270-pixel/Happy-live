<?php

declare(strict_types=1);

namespace Tests\Feature\Realtime;

use App\Services\RealtimeGate;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use Pusher\Pusher;
use Tests\TestCase;

/**
 * RealtimeGate::trigger / triggerBatch: Pusher's batch endpoint (at most 10 events a request, in order) and "everyone but the sender": the
 * X-Socket-ID header of the current request becomes the socket_id of what is published, when the caller asks for it.
 */
final class BatchAndExcludeSenderTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        foreach (['pusher_app_id', 'pusher_key', 'pusher_secret', 'pusher_cluster'] as $row) {
            (new SettingsService())->set($row, '');
        }
        config([
            'broadcasting.connections.pusher.key' => 'qa-key', 'broadcasting.connections.pusher.secret' => 'qa-secret',
            'broadcasting.connections.pusher.app_id' => '1', 'broadcasting.connections.pusher.cluster' => 'eu',
        ]);
    }

    protected function tearDown(): void
    {
        RealtimeGate::useClient(null);
        Mockery::close();
        parent::tearDown();
    }

    private function sender(?string $socketId): void
    {
        $request = Request::create('/api/anything', 'POST');
        if ($socketId !== null) {
            $request->headers->set('X-Socket-ID', $socketId);
        }
        $this->app->instance('request', $request);
    }

    /** @return array{0: Mockery\MockInterface, 1: object} the client and a log of its calls */
    private function client(): array
    {
        $log = new class {
            public array $triggers = [];
            public array $batches = [];
        };
        $client = Mockery::mock(Pusher::class);
        $client->shouldReceive('trigger')->andReturnUsing(function ($channels, $event, $data, $params = []) use ($log) {
            $log->triggers[] = compact('channels', 'event', 'data', 'params');

            return (object) [];
        });
        $client->shouldReceive('triggerBatch')->andReturnUsing(function (array $batch) use ($log) {
            $log->batches[] = $batch;

            return (object) [];
        });
        RealtimeGate::useClient($client);

        return [$client, $log];
    }

    public function test_the_sender_socket_id_is_the_header_when_it_is_well_formed(): void
    {
        $this->sender('123.456');
        $this->assertSame('123.456', RealtimeGate::senderSocketId());

        foreach (['', 'abc', '12.34.56', "1.2\r\nX-Evil: 1", '1.2 ', '.5'] as $bad) {
            $this->sender($bad);
            $this->assertNull(RealtimeGate::senderSocketId(), "'{$bad}' is not a socket id");
        }

        $this->sender(null);
        $this->assertNull(RealtimeGate::senderSocketId());
    }

    public function test_trigger_leaves_the_sender_out_only_when_asked(): void
    {
        [, $log] = $this->client();
        $this->sender('1.2');

        $this->assertTrue(RealtimeGate::trigger('topic.1', 'moved', ['x' => 1]));
        $this->assertTrue(RealtimeGate::trigger(['topic.1', 'topic.2'], 'moved', ['x' => 1], toOthers: true));

        $this->assertSame([], $log->triggers[0]['params']);
        $this->assertSame(['socket_id' => '1.2'], $log->triggers[1]['params']);
        $this->assertSame(['topic.1', 'topic.2'], $log->triggers[1]['channels']);
    }

    public function test_to_others_without_a_header_sends_to_everyone(): void
    {
        [, $log] = $this->client();
        $this->sender(null);

        RealtimeGate::trigger('topic.1', 'moved', [], toOthers: true);

        $this->assertSame([], $log->triggers[0]['params']);
    }

    public function test_a_batch_goes_in_requests_of_ten_in_order_with_the_socket_id_where_asked(): void
    {
        [, $log] = $this->client();
        $this->sender('7.8');
        $events = [];
        for ($i = 1; $i <= 25; $i++) {
            $events[] = ['channel' => 'topic.' . $i, 'name' => 'e', 'data' => ['n' => $i]] + ($i === 3 ? ['to_others' => true] : []) + ($i === 4 ? ['socket_id' => '9.9', 'to_others' => true] : []);
        }

        $this->assertTrue(RealtimeGate::triggerBatch($events));

        $this->assertSame([10, 10, 5], array_map('count', $log->batches));
        $flat = array_merge(...$log->batches);
        $this->assertSame(range(1, 25), array_map(fn ($e) => $e['data']['n'], $flat));
        $this->assertSame('7.8', $flat[2]['socket_id']);
        $this->assertSame('9.9', $flat[3]['socket_id'], 'an explicit socket id wins');
        $this->assertArrayNotHasKey('socket_id', $flat[0]);
        $this->assertArrayNotHasKey('to_others', $flat[2], 'only what Pusher knows goes out');
    }

    public function test_a_malformed_event_throws_before_anything_is_sent(): void
    {
        [, $log] = $this->client();

        foreach ([
            [['channel' => 'a', 'name' => 'b']],
            [['channel' => '', 'name' => 'b', 'data' => 1]],
            [['channel' => 'a', 'name' => 'b', 'data' => 1, 'socket_id' => 'nope']],
            ['not an event'],
        ] as $events) {
            try {
                RealtimeGate::triggerBatch([['channel' => 'ok', 'name' => 'ok', 'data' => 1], ...$events]);
                $this->fail('a malformed event must throw');
            } catch (\InvalidArgumentException) {
                $this->assertSame([], $log->batches);
            }
        }
    }

    public function test_a_failing_request_says_false_stops_there_and_logs_no_message(): void
    {
        $calls = 0;
        $client = Mockery::mock(Pusher::class);
        $client->shouldReceive('triggerBatch')->andReturnUsing(function () use (&$calls) {
            $calls++;
            throw new \RuntimeException('auth_signature=TOPSECRET');
        });
        RealtimeGate::useClient($client);
        $logged = [];
        \Illuminate\Support\Facades\Log::shouldReceive('error')->andReturnUsing(function ($message, $context = []) use (&$logged) {
            $logged[] = json_encode([$message, $context]);
        });
        $events = array_map(fn ($i) => ['channel' => 'c' . $i, 'name' => 'e', 'data' => 1], range(1, 15));

        $this->assertFalse(RealtimeGate::triggerBatch($events));

        $this->assertSame(1, $calls, 'the second request is not sent after the first failed');
        $this->assertStringNotContainsString('TOPSECRET', implode('', $logged));
    }

    public function test_nothing_to_send_is_true_and_no_keys_is_false(): void
    {
        $this->assertTrue(RealtimeGate::triggerBatch([]));

        config([
            'broadcasting.connections.pusher.key' => '', 'broadcasting.connections.pusher.secret' => '',
            'broadcasting.connections.pusher.app_id' => '', 'broadcasting.connections.pusher.cluster' => '',
        ]);
        $this->assertFalse(RealtimeGate::triggerBatch([['channel' => 'a', 'name' => 'b', 'data' => 1]]));
        $this->assertFalse(RealtimeGate::trigger('a', 'b', 1));
    }
}
