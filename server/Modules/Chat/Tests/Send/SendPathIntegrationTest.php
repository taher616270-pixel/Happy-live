<?php

namespace Modules\Chat\Tests\Send;

use Modules\Chat\Http\Middleware\EnsureIdempotentChatMessage;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Tests\Support\RecordsPusherBatches;

class SendPathIntegrationTest extends SendPathIntegrationTestCase
{
    use RecordsPusherBatches;

    // ---------------------------------------------------------------------
    // 🔴 1. No double broadcast through the real send path
    // ---------------------------------------------------------------------

    public function test_one_to_one_send_publishes_two_events_in_one_batch(): void
    {
        $sender = $this->seedUser(1);
        $this->seedUser(2);
        $this->makeRoom(1, 2);
        $spy = $this->recordPusher();

        $request = $this->storeRequest($sender, ['user_id' => 2, 'message' => 'hello once']);
        $request->headers->set('X-Socket-ID', '123.456');

        $this->controller()->store($request);

        $this->assertCount(1, $spy->batches, 'one batch trigger for the whole send');
        $this->assertSame([], $spy->triggers, 'nothing outside the batch');
        [$content, $signal] = $spy->batches[0];
        $this->assertCount(2, $spy->published());
        $this->assertSame('private-encrypted-chat.dm.1_2', $content['channel']);
        $this->assertSame('message', $content['name']);
        $this->assertSame('123.456', $content['socket_id'], 'the own device of the sender is left out');
        $this->assertSame('private-user.2', $signal['channel']);
        $this->assertSame('chat-updated', $signal['name']);
        $this->assertArrayNotHasKey('message', $signal['data'], 'the list signal carries no text');
        $this->assertSame(['chat_room_id', 'server_seq', 'unread'], array_keys($signal['data']));
    }

    public function test_a_send_queues_its_broadcast_and_leaves_nothing_behind_on_the_app(): void
    {
        $sender = $this->seedUser(1);
        $this->seedUser(2);
        $this->makeRoom(1, 2);
        config(['queue.default' => 'database']);
        \Illuminate\Support\Facades\Queue::fake();
        $terminating = new \ReflectionProperty($this->app, 'terminatingCallbacks');
        $before = count($terminating->getValue($this->app));

        $this->controller()->store($this->storeRequest($sender, ['user_id' => 2, 'message' => 'one']));
        $this->controller()->store($this->storeRequest($sender, ['user_id' => 2, 'message' => 'two']));

        \Illuminate\Support\Facades\Queue::assertPushedOn('realtime', \Modules\Chat\Jobs\BroadcastChatMessage::class);
        \Illuminate\Support\Facades\Queue::assertPushed(\Modules\Chat\Jobs\BroadcastChatMessage::class, 2);
        $this->assertSame($before, count($terminating->getValue($this->app)), 'an after-response closure would pile up on a long-lived Octane app and publish every earlier message again');
    }

    public function test_send_persists_exactly_one_message_row(): void
    {
        $sender = $this->seedUser(1);
        $this->seedUser(2);
        $roomId = $this->makeRoom(1, 2);

        $request = $this->storeRequest($sender, ['user_id' => 2, 'message' => 'single row']);

        $this->controller()->store($request);

        $this->assertSame(
            1,
            (int) DB::table('chat_messages')->where('chat_room_id', $roomId)->count(),
            'a single 1:1 send must persist exactly one message'
        );
    }

    public function test_a_pre_uploaded_voice_message_keeps_its_duration_for_the_receiver(): void
    {
        $sender = $this->seedUser(1);
        $this->seedUser(2);
        $roomId = $this->makeRoom(1, 2);
        if (! \Illuminate\Support\Facades\Schema::hasColumn('message_albums', 'chat_room_id')) {
            \Illuminate\Support\Facades\Schema::table('message_albums', fn ($t) => $t->unsignedBigInteger('chat_room_id')->nullable());
        }

        \Illuminate\Support\Facades\Storage::fake('public');
        config(['filesystems.default' => 'public']);
        \Illuminate\Support\Facades\Storage::disk('public')->put('chat/v.m4a', 'x');
        \Modules\Chat\Support\ChatUploads::record(1, 'chat/v.m4a');
        $request = $this->storeRequest($sender, ['user_id' => 2, 'type' => 'audio', 'file' => 'chat/v.m4a', 'duration' => '9']);

        $this->controller()->store($request);

        $row = DB::table('chat_messages')->where('chat_room_id', $roomId)->first();
        $this->assertSame('voice', $row->type);
        $this->assertSame(9, (int) $row->duration, 'the voice bubble of the receiver shows the length the sender recorded');
    }


    public function test_repeat_idempotency_key_creates_one_row_and_returns_existing(): void
    {
        $sender = $this->seedUser(1);
        $this->seedUser(2);
        $roomId = $this->makeRoom(1, 2);

        $key = 'outbox-uid-abc';

        $first = $this->runPipeline($sender, ['user_id' => 2, 'message' => 'idem first'], $key);
        $firstReached = $first['reached'];

        $afterFirst = (int) DB::table('chat_messages')->where('chat_room_id', $roomId)->count();

        $second = $this->runPipeline($sender, ['user_id' => 2, 'message' => 'idem retry'], $key);

        $afterSecond = (int) DB::table('chat_messages')->where('chat_room_id', $roomId)->count();

        $this->assertTrue($firstReached, 'first unique key must reach store()');
        $this->assertSame(1, $afterFirst, 'first send persists exactly one row');
        $this->assertFalse($second['reached'], 'repeat key must short-circuit in middleware, not reach store()');
        $this->assertSame(1, $afterSecond, 'repeat key must NOT create a second row');

        $this->assertSame(200, $second['status'], 'idempotent replay must not 500');
        $stored = DB::table('chat_messages')->where('chat_room_id', $roomId)->first();
        $this->assertSame(
            (int) $stored->id,
            (int) ($second['body']['message']['id'] ?? -1),
            'replay must return the stored message id'
        );
        $this->assertSame('idem first', $stored->message);
    }


    public function test_broadcast_payload_contains_client_key_and_server_seq(): void
    {
        $sender = $this->seedUser(1);
        $this->seedUser(2);
        $this->makeRoom(1, 2);

        $key = 'payload-uid-1';

        $spy = $this->recordPusher();

        $request = $this->storeRequest($sender, ['user_id' => 2, 'message' => 'with keys'], $key);
        $this->controller()->store($request);

        // The content event carries the message payload (the dedup/ordering keys live on the message, not the room).
        $payload = (array) $spy->batches[0][0]['data'];
        $this->assertSame($key, $payload['client_key'] ?? null);
        $this->assertNotNull($payload['server_seq'] ?? null);
        $this->assertGreaterThanOrEqual(1, (int) $payload['server_seq']);
    }


    private function runPipeline(\App\Models\User $sender, array $body, ?string $key): array
    {
        $request = $this->storeRequest($sender, $body, $key);

        $reached = false;
        $response = (new EnsureIdempotentChatMessage())->handle($request, function () use (&$reached, $sender, $body, $key) {
            $reached = true;

            $storeRequest = $this->storeRequest($sender, $body, $key);
            $result = $this->controller()->store($storeRequest);

            return $this->toResponse($result);
        });

        return [
            'reached' => $reached,
            'status'  => $response->getStatusCode(),
            'body'    => json_decode($response->getContent(), true) ?? [],
        ];
    }

    private function toResponse($result): \Symfony\Component\HttpFoundation\Response
    {
        if ($result instanceof \Symfony\Component\HttpFoundation\Response) {
            return $result;
        }

        return response()->json($result);
    }
}
