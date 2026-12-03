<?php

namespace App\Jobs;

use App\Models\User;
use App\Domain\Services\BanEnforcer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * The second pass of a ban's physical enforcement (kick, release, stop): catches whoever slipped
 * into a space after the first lookup, and retries what the engine refused the first time. The
 * ban itself never depends on it; the API refusal already holds.
 */
class SweepBanEnforcementJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [5, 15, 60, 300];

    /**
     * @param  list<string>  $fullTypes
     * @param  list<string>  $restrictions
     */
    public function __construct(public int $userId, public array $fullTypes, public array $restrictions)
    {
        $this->onQueue('notification');
    }

    public function handle(BanEnforcer $enforcer): void
    {
        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        if ($enforcer->sweep($user, $this->fullTypes, $this->restrictions) > 0) {
            throw new \RuntimeException('ban enforcement incomplete for user ' . $this->userId);
        }
    }
}
