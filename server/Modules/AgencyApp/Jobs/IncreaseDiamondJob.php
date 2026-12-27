<?php

namespace Modules\AgencyApp\Jobs;

use App\Facades\RedisService;
use GuzzleHttp\Client;
use Database\Seeders\config;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Database\UniqueConstraintViolationException;

class IncreaseDiamondJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Class-level default (NOT constructor-promoted): jobs serialized before
    // this field existed unserialize with null and fall back to now() inside
    // incrementMonthlyDiamond, so an in-flight queue survives the deploy.
    public ?int $sentAt = null;

    // Same reasoning as $sentAt above: in-flight jobs serialized before this
    // field existed unserialize with the class default (0), which lands the
    // increment in the agency_id=0 bucket instead of crashing or losing it.
    public int $agencyId = 0;

    // voice-room/meow-live-backend#392: plain, NOT constructor-promoted,
    // defaults to null on unserialize - a job already queued under the old
    // signature (dispatched before this deploy, sitting in Redis) unserializes
    // without this property at all and simply skips the claim below (the old,
    // unguarded behaviour), never a crash. Same reasoning as
    // LogUserCoinProfit::$dispatchKey (#212).
    public ?string $dispatchKey = null;

    public function __construct(private int $userId, private float $value, ?int $sentAt = null, int $agencyId = 0, ?string $dispatchKey = null)
    {
        $this->sentAt = $sentAt;
        $this->agencyId = $agencyId;
        $this->dispatchKey = $dispatchKey;
    }

    /**
     * #392: dispatch() can succeed (the job genuinely reaches the queue and
     * WILL run) while the worker that ran it is killed, times out, or loses
     * its connection right after incrementMonthlyDiamond() commits but
     * before it can ack - Laravel redelivers the same job, and a plain
     * increment with no memory of having already run adds the same diamonds
     * a second time. Same fix as LogUserCoinProfit/LogUserCumulativeCoinProfit
     * (#212, hardened by #364): the claim and the increment commit in ONE
     * transaction, so a crash between them rolls back together - a retry
     * either sees no claim (safe to run) or a claim that is guaranteed to
     * already carry its increment (safe to skip), never a claim with no
     * increment behind it.
     *
     * No key (a job dispatched before this deploy) = unguarded, exactly as
     * before - it will not throw, and it will not double-apply on its own
     * (it only runs once, since it predates this fix's retry policy change).
     */
    public function handle(): void
    {
        if ($this->dispatchKey === null) {
            incrementMonthlyDiamond($this->userId, $this->value, $this->sentAt, $this->agencyId);

            return;
        }

        try {
            DB::transaction(function () {
                DB::table('increase_diamond_dispatch_claims')->insert([
                    'dispatch_key' => $this->dispatchKey,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                incrementMonthlyDiamond($this->userId, $this->value, $this->sentAt, $this->agencyId);
            });
        } catch (UniqueConstraintViolationException $e) {
            // already claimed (and, since the claim only ever commits
            // together with its increment, already applied) by a prior
            // attempt.
        }
    }
}
