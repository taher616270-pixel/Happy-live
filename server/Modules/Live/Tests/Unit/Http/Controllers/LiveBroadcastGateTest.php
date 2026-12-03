<?php

namespace Modules\Live\Tests\Unit\Http\Controllers;

use Modules\Live\Events\LiveStreamWebhookReceived;
use Modules\Live\Http\Controllers\Api\LiveStreamWebhookController;
use Modules\Live\Listeners\BroadcastOnAirListener;
use Modules\Live\Services\StreamLifecycle;
use Modules\Live\Services\StreamQuery;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Pins the "early broadcast" fix: a live room appears in the lives/trending list
 * ONLY once the host has actually started broadcasting (first VIDEO
 * track_published on the UTD-Stream engine), not the moment the host opens the
 * room over HTTP.
 *
 * Source-reflection style (no DB), matching the project's pure unit tests.
 */
class LiveBroadcastGateTest extends TestCase
{
    private function methodSource(string $class, string $method): string
    {
        $ref = new ReflectionMethod($class, $method);
        $file = file($ref->getFileName());

        return implode('', array_slice(
            $file,
            $ref->getStartLine() - 1,
            $ref->getEndLine() - $ref->getStartLine() + 1
        ));
    }

    public function test_lives_list_gates_on_is_broadcasting_not_is_afk(): void
    {
        // the list is the one query every list of the page is made from
        $list = $this->methodSource(StreamQuery::class, 'onAirQuery');

        // The list is gated on the real broadcasting flag, in addition to is_live.
        $this->assertStringContainsString("->where('is_broadcasting', true)", $list);
        $this->assertStringContainsString("->where('is_live', true)", $list);

        // The old too-early gate must not be in the lives query.
        $this->assertStringNotContainsString('is_afk', $list);
    }

    public function test_owner_video_publish_sets_broadcasting(): void
    {
        // The broadcast's webhook controller only tells its listener; the VIDEO branch is the listener's.
        $ctl = $this->methodSource(LiveStreamWebhookController::class, 'handle');
        $this->assertStringContainsString('new LiveStreamWebhookReceived($event, $request->all())', $ctl);
        $this->assertStringNotContainsString('setBroadcasting', $ctl);

        $src = $this->methodSource(BroadcastOnAirListener::class, 'handle');

        // Only a VIDEO track from the stream OWNER opens the broadcast.
        $this->assertStringContainsString("trackType() !== 'VIDEO'", $src);
        $this->assertStringContainsString('(int) $stream->owner_id', $src);
        $this->assertStringContainsString("'track_published' => true", $src);
        $this->assertStringContainsString('setBroadcasting($stream, $on)', $src);
    }

    public function test_owner_stop_paths_clear_broadcasting(): void
    {
        $listener = $this->methodSource(BroadcastOnAirListener::class, 'handle');

        // Owner unpublishes video.
        $this->assertStringContainsString("'track_unpublished' => false", $listener);

        // Owner leaves (crash / clean exit).
        $this->assertStringContainsString("'participant_left'", $listener);
        $this->assertStringContainsString('setBroadcasting($stream, false)', $listener);

        // The engine's room finished: the lifecycle ends the stream and clears the flag.
        $this->assertStringContainsString("'room_finished'", $listener);
        $end = $this->methodSource(StreamLifecycle::class, 'end');
        $this->assertStringContainsString("'is_broadcasting' => false", $end);
    }

    public function test_track_type_helper_normalizes_numeric_enum(): void
    {
        // The engine forwards the raw numeric protobuf enum under the default v1
        // schema; the helper must map 0/1/2 -> AUDIO/VIDEO/DATA and pass strings.
        $src = $this->methodSource(LiveStreamWebhookReceived::class, 'trackType');
        $this->assertStringContainsString('ctype_digit', $src);
        $this->assertStringContainsString('self::TRACK_TYPE_NAMES', $src);

        $this->assertSame('VIDEO', (new LiveStreamWebhookReceived('track_published', ['track' => ['type' => 1]]))->trackType());
        $this->assertSame('AUDIO', (new LiveStreamWebhookReceived('track_published', ['track' => ['type' => '0']]))->trackType());
        $this->assertSame('VIDEO', (new LiveStreamWebhookReceived('track_published', ['track' => ['type' => 'video']]))->trackType());
        $this->assertNull((new LiveStreamWebhookReceived('track_published', ['track' => ['type' => 9]]))->trackType());
    }
}
