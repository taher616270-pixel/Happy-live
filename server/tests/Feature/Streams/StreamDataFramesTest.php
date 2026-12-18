<?php

declare(strict_types=1);

namespace Tests\Feature\Streams;

use App\Jobs\PushStreamDataJob;
use App\Support\NullPorts\NullStreamEngine;
use App\Support\StreamData;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The data channel of the engine (it was the voice rooms' RoomData, moved to the base 12-12 so a feature that keeps its own engine sends its frames
 * without the rooms): ONE frame shape - {Action, MessageContent, ...} in that key order, the client contract - and ONE failure policy: the frame is queued,
 * the request never waits and never breaks.
 */
final class StreamDataFramesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    /** @return array{room: string, payload: string, to: mixed, engine: ?string} */
    private function pushed(): array
    {
        Queue::assertPushed(PushStreamDataJob::class, 1);
        $job = Queue::pushed(PushStreamDataJob::class)->first();
        $read = fn (string $name) => (new \ReflectionProperty(PushStreamDataJob::class, $name))->getValue($job);

        return ['room' => $read('roomName'), 'payload' => $read('payload'), 'to' => $read('destinationIdentities'), 'engine' => $read('engine')];
    }

    public function test_a_frame_to_everyone_is_action_then_content_then_the_sender(): void
    {
        $this->assertNull(StreamData::default()->sendToStream('SendCustomCommand', 55, 7, '{"messageContent":{"message":"x"}}'));

        $this->assertSame([
            'room' => '55',
            'payload' => '{"Action":"SendCustomCommand","MessageContent":"{\"messageContent\":{\"message\":\"x\"}}","FromUserId":7}',
            'to' => null,
            'engine' => null,
        ], $this->pushed());
    }

    public function test_a_frame_with_a_name_carries_the_user_and_the_name(): void
    {
        StreamData::default()->sendToStream_2('UserJoin', 'room-1', 8, 'Sara', 'hello');

        $pushed = $this->pushed();
        $this->assertSame('room-1', $pushed['room']);
        $this->assertSame('{"Action":"UserJoin","MessageContent":"hello","UserId":8,"UserName":"Sara"}', $pushed['payload']);
        $this->assertNull($pushed['to']);
    }

    public function test_a_frame_to_one_person_names_him_as_the_destination(): void
    {
        StreamData::default()->sendToStream_4('SendCustomCommand', 55, 7, 99, 'for you');

        $pushed = $this->pushed();
        $this->assertSame('{"Action":"SendCustomCommand","MessageContent":"for you","FromUserId":7}', $pushed['payload']);
        $this->assertSame(99, $pushed['to']);
    }

    public function test_the_test_flag_never_reaches_the_frame(): void
    {
        StreamData::default()->sendToStream('A', 1, 2, 'c', 'true');

        $this->assertSame('{"Action":"A","MessageContent":"c","FromUserId":2}', $this->pushed()['payload']);
    }

    public function test_a_frame_with_no_room_of_its_own_goes_to_the_room_of_the_request(): void
    {
        request()->merge(['room_id' => 'from-request']);

        StreamData::default()->sendToStream('A', null, 2, 'c');

        $this->assertSame('from-request', $this->pushed()['room']);
    }

    public function test_a_frame_with_no_room_at_all_is_not_sent(): void
    {
        $this->assertNull(StreamData::default()->sendToStream('A', null, 2, 'c'));
        $this->assertNull(StreamData::default()->sendToStream_4('A', '', 2, 3, 'c'));

        Queue::assertNothingPushed();
    }

    public function test_a_sender_may_name_the_engine_client_its_frames_go_through(): void
    {
        StreamData::via(NullStreamEngine::class)->sendToStream('A', 3, 2, 'c');

        $this->assertSame(NullStreamEngine::class, $this->pushed()['engine']);
    }

    public function test_a_class_that_is_not_an_engine_client_cannot_be_named(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        StreamData::via(\stdClass::class);
    }

    public function test_a_frame_that_is_not_json_is_logged_and_never_queued_as_an_empty_one(): void
    {
        Log::spy();

        $this->assertNull(StreamData::default()->sendToStream('A', 3, 2, "bad \xB1\x31 utf8"));

        Queue::assertNothingPushed();
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message) => $message === 'StreamData::push frame is not json');
    }

    public function test_a_queue_that_refuses_the_frame_never_breaks_the_request(): void
    {
        Log::spy();
        $this->mock(\Illuminate\Contracts\Bus\Dispatcher::class, fn ($mock) => $mock->shouldReceive('dispatch')->andThrow(new \RuntimeException('redis is down')));

        $this->assertNull(StreamData::default()->sendToStream('A', 3, 2, 'c'));

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message) => $message === 'StreamData::push exception');
    }
}
