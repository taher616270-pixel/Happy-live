<?php

declare(strict_types=1);

namespace Tests\Unit\Streams;

use App\Events\UtdStreamWebhookReceived;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The engine webhook as the features that follow it read it: the track type under both schemas, the participant and the engine room. */
final class UtdStreamWebhookReceivedTest extends TestCase
{
    /** @return array<string, array{0: mixed, 1: ?string}> */
    public static function trackTypes(): array
    {
        return [
            'v1 numeric audio' => [0, 'AUDIO'],
            'v1 numeric video' => [1, 'VIDEO'],
            'v1 numeric data' => [2, 'DATA'],
            'v1 numeric as a string' => ['1', 'VIDEO'],
            'an unknown number' => [7, null],
            'v2 name' => ['video', 'VIDEO'],
            'v2 name already upper' => ['AUDIO', 'AUDIO'],
            'a float is no type' => [1.5, null],
            'null' => [null, null],
        ];
    }

    #[DataProvider('trackTypes')]
    public function test_the_track_type_is_the_name_under_either_schema(mixed $type, ?string $name): void
    {
        $this->assertSame($name, (new UtdStreamWebhookReceived('track_published', ['track' => ['type' => $type]]))->trackType());
    }

    public function test_no_track_at_all_has_no_type(): void
    {
        $this->assertNull((new UtdStreamWebhookReceived('room_finished', []))->trackType());
    }

    public function test_the_participant_and_the_engine_room_as_the_body_carries_them(): void
    {
        $event = new UtdStreamWebhookReceived('participant_left', ['participant' => ['identity' => '42'], 'room' => ['name' => 'stream-9']]);

        $this->assertSame('participant_left', $event->name);
        $this->assertSame(42, $event->participantId());
        $this->assertSame('stream-9', $event->roomName());

        $empty = new UtdStreamWebhookReceived('x', ['room' => ['name' => 5]]);
        $this->assertSame(0, $empty->participantId());
        $this->assertNull($empty->roomName(), 'a room name that is not a string is no name');
    }
}
