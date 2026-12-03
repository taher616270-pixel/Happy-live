<?php

declare(strict_types=1);

namespace Modules\Chat\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

final class RoomFanOut
{
    public static function queue(): string
    {
        $name = trim((string) config('chat.rooms_queue'));
        if ($name !== '') {
            return $name;
        }

        $private = trim((string) config('queue.connections.realtime.queue'));

        return $private === '' ? 'realtime' : $private;
    }

    public static function dispatch(array $jobs): void
    {
        if ($jobs === []) {
            return;
        }

        $connection = (string) config('queue.default');
        if ($connection === 'sync') {
            foreach ($jobs as $job) {
                try {
                    $job->handle();
                } catch (\Throwable $e) {
                    Log::warning('RoomFanOut.inline_job_failed', ['job' => $job::class, 'error' => $e->getMessage()]);
                }
            }

            return;
        }

        Queue::connection($connection)->bulk($jobs, '', self::queue());
    }

    public static function dispatchOne(object $job): void
    {
        self::dispatch([$job]);
    }
}
