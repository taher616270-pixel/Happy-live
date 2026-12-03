<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Support\IdentityAttributes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Sends the CURRENT identity of one user to every enabled receiver (the whole map, so what changed meanwhile is in it too; a key that has no value now goes as ""). */
class PushIdentityAttributesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 3;
    public $timeout = 60;

    public function __construct(public int $userId, public bool $retried = false)
    {
        $this->onQueue('notification');
    }

    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(): void
    {
        // first: a change from now on schedules a new push instead of being swallowed by this one
        Cache::forget(IdentityAttributes::pendingKey($this->userId));

        if (! IdentityAttributes::sendEnabled()) {
            return;
        }

        $minted = (bool) Cache::get(IdentityAttributes::mintedKey($this->userId));
        $reachedNobody = false;
        $failed = [];

        foreach (IdentityAttributes::sinks() as $owner => $sink) {
            try {
                // the values, and "" for a key with no value now (the engine merges; "" deletes the key)
                $attrs = IdentityAttributes::pushPayload($this->userId, $sink);
                if ($attrs === []) {
                    continue;
                }
                $outcome = null;
                $answer = $sink->putUserAttributes((string) $this->userId, $attrs, $outcome);
            } catch (Throwable $e) {
                Log::error('identity attributes: a receiver threw', ['owner' => $owner, 'user_id' => $this->userId, 'exception' => $e]);
                $failed[] = $owner;

                continue;
            }

            if (! ($outcome['delivered'] ?? false)) {
                $status = $outcome['status'] ?? null;
                if ($status === null || $status >= 500) {
                    $failed[] = $owner;
                } else {
                    Log::error('identity attributes: the engine refused', ['owner' => $owner, 'user_id' => $this->userId, 'status' => $status]);
                }

                continue;
            }

            if (is_array($answer) && ($answer['rooms'] ?? null) === 0) {
                $reachedNobody = true;
            }
        }

        if ($reachedNobody && $minted && ! $this->retried) {
            // the push landed between the token and the connection of the user: say it once more after he is in
            self::dispatch($this->userId, true)->delay(15);
        }

        if ($failed !== []) {
            throw new \RuntimeException('identity attributes not delivered to: ' . implode(',', $failed));
        }
    }

    public function failed(Throwable $e): void
    {
        Log::error('identity attributes: push gave up', ['user_id' => $this->userId, 'exception' => $e]);
    }
}
