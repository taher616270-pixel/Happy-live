<?php

namespace Modules\Chat\Tests\Support;

use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Pusher\Pusher;

/**
 * The broadcast connection of a test becomes a real PusherBroadcaster over a Pusher client that records its batch triggers (and
 * every single trigger) instead of calling the network: what the chat publishes can be counted and read exactly as Pusher would get it.
 */
trait RecordsPusherBatches
{
    protected ?object $pusherSpy = null;

    protected function recordPusher(): object
    {
        $spy = new class('key', 'secret', '1', ['cluster' => 'eu']) extends Pusher {
            /** @var array<int, array<int, array>> */
            public array $batches = [];

            /** @var array<int, array> */
            public array $triggers = [];

            /** A test makes Pusher fail: the next N batches throw, the trigger calls numbered here (1 is the first) throw, or everything throws while $down. */
            public int $failBatchTimes = 0;

            public array $failTriggerNumbers = [];

            public bool $down = false;

            private int $triggerCalls = 0;

            public function triggerBatch(array $batch = [], bool $already_encoded = false): object
            {
                if ($this->down || $this->failBatchTimes > 0) {
                    $this->failBatchTimes--;
                    throw new \RuntimeException('pusher is down');
                }
                $this->batches[] = $batch;

                return (object) [];
            }

            public function trigger($channels, string $event, $data, array $params = [], bool $already_encoded = false): object
            {
                if ($this->down || in_array(++$this->triggerCalls, $this->failTriggerNumbers, true)) {
                    throw new \RuntimeException('pusher is down');
                }
                $this->triggers[] = ['channels' => (array) $channels, 'event' => $event, 'data' => $data, 'params' => $params];

                return (object) [];
            }

            /** every event published, flattened */
            public function published(): array
            {
                $all = array_merge(...($this->batches ?: [[]]));
                foreach ($this->triggers as $t) {
                    foreach ($t['channels'] as $c) {
                        $all[] = ['channel' => $c, 'name' => $t['event'], 'data' => $t['data']];
                    }
                }

                return $all;
            }
        };

        config(['broadcasting.default' => 'recorded', 'broadcasting.connections.recorded' => ['driver' => 'recorded']]);
        app(BroadcastManager::class)->extend('recorded', fn () => new PusherBroadcaster($spy));
        app(BroadcastManager::class)->purge('recorded');

        return $this->pusherSpy = $spy;
    }
}
