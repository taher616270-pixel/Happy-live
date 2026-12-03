<?php

namespace Modules\VoiceRooms\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Entities\LiveTime;
use Modules\VoiceRooms\Services\MicSessions;

/**
 * Before the mic-hours rule goes live: every mic timer still open after more than 12 hours is a timer whose close never came, and nobody saw its
 * host on the mic. It is ended with ZERO hours (never credited). Run once at deploy (the deploy owner runs it); safe to run again.
 */
class EndStaleMicTimers extends Command
{
    protected $signature = 'voice-rooms:end-stale-mic-timers {--dry-run : only count them}';

    protected $description = 'End with zero hours every mic timer open for more than 12 hours';

    public function handle(): int
    {
        $cutoff = Carbon::now(config('app.timezone'))->timestamp - MicSessions::MAX_SESSION_SECONDS;
        $stale = LiveTime::query()->whereNull('end_time')->where('start_time', '<', $cutoff)->count();

        if ($this->option('dry-run')) {
            $this->info("{$stale} open mic timers are older than 12 hours (dry run: nothing changed).");

            return self::SUCCESS;
        }

        $ended = MicSessions::endStaleTimers();
        $this->info("{$ended} stale mic timers ended with zero hours.");

        return self::SUCCESS;
    }
}
