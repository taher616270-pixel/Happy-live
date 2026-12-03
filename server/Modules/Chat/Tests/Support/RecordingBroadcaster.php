<?php

namespace Modules\Chat\Tests\Support;

use Illuminate\Broadcasting\Broadcasters\Broadcaster;

/** A realtime connection for the tests that keeps what was published, as {channels, event, payload}. */
final class RecordingBroadcaster extends Broadcaster
{
    public function __construct(public \ArrayObject $log)
    {
    }

    public static function install(): \ArrayObject
    {
        $log = new \ArrayObject();
        app('config')->set('broadcasting.connections.recording', ['driver' => 'recording']);
        app('config')->set('broadcasting.default', 'recording');
        app(\Illuminate\Broadcasting\BroadcastManager::class)->extend('recording', fn () => new RecordingBroadcaster($log));

        return $log;
    }

    public function auth($request)
    {
    }

    public function validAuthenticationResponse($request, $result)
    {
    }

    public function broadcast(array $channels, $event, array $payload = [])
    {
        $this->log->append(['channels' => $channels, 'event' => $event, 'payload' => $payload]);
    }
}
