<?php

namespace Modules\VoiceRooms\Console\Commands;

use Illuminate\Console\Command;
use Modules\VoiceRooms\Gifts\Support\RoomRank;

/**
 * Writes every room's Room Rank of the month from the gift ledger. The counter is moved by each committed gift; this puts right whatever a
 * crash between a commit and its event, or a flushed cache, left out. One grouped read, hourly.
 */
class ReconcileRoomRank extends Command
{
    protected $signature = 'voice_rooms:room-rank-reconcile';

    protected $description = 'Write the Room Rank counter of every room from the gift ledger (this month)';

    public function handle(): int
    {
        $this->info('rooms written: ' . RoomRank::reconcile());

        return self::SUCCESS;
    }
}
