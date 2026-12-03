<?php

namespace Modules\Chat\Tests\Support;

use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Pusher\Pusher;

trait PusherThatRefuses
{
    protected function pusherRefuses(string $why = 'Over limit'): object
    {
        $spy = new class('key', 'secret', '1', ['cluster' => 'eu']) extends Pusher {
            public int $attempts = 0;

            public string $why = '';

            public function triggerBatch(array $batch = [], bool $already_encoded = false): object
            {
                $this->attempts++;
                throw new \Pusher\ApiErrorException($this->why, 403);
            }

            public function trigger($channels, string $event, $data, array $params = [], bool $already_encoded = false): object
            {
                $this->attempts++;
                throw new \Pusher\ApiErrorException($this->why, 403);
            }
        };
        $spy->why = $why;

        config(['broadcasting.default' => 'refusing', 'broadcasting.connections.refusing' => ['driver' => 'refusing']]);
        app(BroadcastManager::class)->extend('refusing', fn () => new PusherBroadcaster($spy));
        app(BroadcastManager::class)->purge('refusing');

        return $spy;
    }
}
