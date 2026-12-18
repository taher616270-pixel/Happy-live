<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\StreamEngine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Publishes ONE data frame to the stream engine from a queue worker.
 *
 * send-data frames are fire-and-forget signals (no caller reads the engine's response), yet they ran synchronously inside the HTTP request:
 * whenever the engine degraded, every frame held an Octane worker for up to the full send-data timeout (139 cURL timeouts in 24h on
 * 2026-06-12, 6-10s each). Queuing caps the request-path cost at a Redis enqueue; transport failures stay logged + circuit-broken inside
 * the engine client.
 *
 * `$engine` is the class NAME of the engine client the frame goes through (a plain string, so the payload stays a few bytes and survives a
 * deploy); null = the engine the base resolves for the contract. A name that is not a class implementing the contract is never built.
 */
class PushStreamDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** $destinationIdentities mirrors the engine client's streamSendData: a single identity (int|string) or a list. */
    public function __construct(
        private string $roomName,
        private string $payload,
        private array|string|int|null $destinationIdentities = null,
        private ?string $engine = null,
    ) {
    }

    public function handle(): void
    {
        try {
            if ($this->engine !== null && ! is_a($this->engine, StreamEngine::class, true)) {
                Log::error('PushStreamDataJob.engine_refused', ['room' => $this->roomName, 'engine' => $this->engine]);

                return;
            }

            app($this->engine ?? StreamEngine::class)->streamSendData($this->roomName, $this->payload, $this->destinationIdentities);
        } catch (\Throwable $e) {
            Log::error('PushStreamDataJob.send_failed', [
                'room' => $this->roomName,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
