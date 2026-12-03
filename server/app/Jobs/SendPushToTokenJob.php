<?php

namespace App\Jobs;

use App\Helpers\Common;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One push to one device token, queued so the request that raised it never waits on the push provider. It replaces
 * dispatch(closure)->afterResponse(), which on a long-lived app (Octane) piles callbacks up and replays them on every later request.
 */
class SendPushToTokenJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function __construct(public readonly string $token, public readonly string $title, public readonly string $body)
    {
        $this->onQueue('notification');
    }

    public function handle(): void
    {
        Common::send_firebase_notification($this->token, $this->title, $this->body);
    }
}
