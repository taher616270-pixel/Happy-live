<?php

declare(strict_types=1);

namespace Modules\Live\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Live\Services\LiveStreamEngine;

/**
 * Pushes in-stream realtime frames (a gift's animation) to ONE live stream over the live engine, off the request path: the engine's send-data
 * call can take up to its HTTP timeout and a gift is the busiest request of the app. Each frame is a ready JSON string in the envelope the
 * client already reads. A frame the engine did not take is logged with the stream id, and the job fails so the payload stays in failed_jobs
 * (a gift was paid and nothing was shown). Dispatch it only through dispatchRoomFrame() (the dedicated frames queue pool).
 */
class SendStreamDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** @param string[] $jsonFrames */
    public function __construct(
        private int|string $streamId,
        private int|string $fromUserId,
        private array $jsonFrames,
    ) {
    }

    public function handle(): void
    {
        $undelivered = 0;

        foreach ($this->jsonFrames as $json) {
            if (! is_string($json) || $json === '') {
                continue;
            }
            $outcome = null;
            try {
                app(LiveStreamEngine::class)->streamSendData((string) $this->streamId, json_encode([
                    'Action' => 'SendCustomCommand',
                    'MessageContent' => $json,
                    'FromUserId' => $this->fromUserId,
                ]), null, $outcome);
            } catch (\Throwable $e) {
                $outcome = ['delivered' => false, 'reason' => 'exception'];
                Log::error('SendStreamDataJob.send_failed', ['stream_id' => $this->streamId, 'error' => $e->getMessage()]);
            }
            if (! ($outcome['delivered'] ?? false)) {
                $undelivered++;
            }
        }

        if ($undelivered > 0) {
            Log::error('stream_frame.undelivered', ['stream_id' => $this->streamId, 'frames' => $undelivered]);
            $this->fail(new \RuntimeException("{$undelivered} stream frame(s) were not delivered"));
        }
    }
}
