<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class UpdateUserLastSeenJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public $tries = 3;

    /**
     * The number of seconds the job can run before timing out.
     */
    public $timeout = 60;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $userId
    ) {
        // Run on default queue to not block critical operations
        $this->onQueue('default');
    }

    /**
     * Execute the job.
     *
     * This job handles the heavy operations that were previously blocking
     * the request cycle in UpdateLastSeen middleware:
     * 1. Announce the user's arrival (UserSeen) to whoever listens
     * 2. Update user's last_seen_at timestamp
     */
    public function handle(): void
    {
        $startTime = microtime(true);

        try {
            $user = User::find($this->userId);

            if (!$user) {
                Log::warning("UpdateUserLastSeenJob: User not found", ['user_id' => $this->userId]);
                return;
            }

            // A feature that owes the user something on arrival listens to this
            $seenStartTime = microtime(true);
            event(new \App\Events\Users\UserSeen((int) $user->id));
            $seenTime = microtime(true) - $seenStartTime;

            // Update last_seen_at and online status
            $user->update([
                'last_seen_at' => now(),
                'online' => true,
            ]);

            $totalTime = microtime(true) - $startTime;

            // Log slow operations
            if ($totalTime > 20) {
                Log::info("UpdateUserLastSeenJob: Performance metrics", [
                    'user_id' => $this->userId,
                    'total_time' => round($totalTime, 2) . 's',
                    'seen_event_time' => round($seenTime, 2) . 's',
                ]);
            }

        } catch (\Throwable $e) {
            $totalTime = microtime(true) - $startTime;

            Log::error("UpdateUserLastSeenJob: Failed", [
                'user_id' => $this->userId,
                'error' => $e->getMessage(),
                'execution_time' => round($totalTime, 2) . 's',
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("UpdateUserLastSeenJob: Failed permanently after {$this->tries} attempts", [
            'user_id' => $this->userId,
            'error' => $exception->getMessage(),
        ]);
    }
}
