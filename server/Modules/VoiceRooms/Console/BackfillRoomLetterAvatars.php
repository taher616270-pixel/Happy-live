<?php

namespace Modules\VoiceRooms\Console;

use App\Console\Commands\BackfillLetterAvatars;
use Modules\VoiceRooms\Entities\Room;
use App\Services\LetterAvatarService;

/**
 * The rooms' half of letter-avatar:backfill (it used to be `--entity=room` there). Same rules: only rooms with no cover (or, under
 * --repair-missing, whose file is gone), idempotent, chunked; the generic helpers are the base command's.
 */
class BackfillRoomLetterAvatars extends BackfillLetterAvatars
{
    protected $signature = 'rooms:letter-avatar-backfill
        {--chunk=200 : Rows per chunk}
        {--limit=0 : Stop after N generations (0 = no limit)}
        {--repair-missing : Also regenerate when the stored path points at a file that no longer exists}
        {--dry-run : Report what would change without writing}';

    protected $description = 'Generate stored letter avatars for rooms with an empty cover';

    public function handle(LetterAvatarService $service): int
    {
        $this->limit = max(0, (int) $this->option('limit'));
        $this->dry = (bool) $this->option('dry-run');
        $this->repairMissing = (bool) $this->option('repair-missing');

        $this->backfillRooms($service, max(1, (int) $this->option('chunk')));

        $this->info(($this->dry ? '[dry-run] ' : '') . "Done. Generated: {$this->generated}");

        return self::SUCCESS;
    }

    private function backfillRooms(LetterAvatarService $service, int $chunk): void
    {
        Room::query()
            ->withoutProfileAppends()
            ->when(! $this->repairMissing, fn($q) => $q->where(fn($w) => $w->whereNull('room_cover')->orWhere('room_cover', '')))
            ->orderBy('id')
            ->chunkById($chunk, function ($rooms) use ($service) {
                foreach ($rooms as $room) {
                    if ($this->reachedLimit()) {
                        return false;
                    }
                    if (! $this->needsAvatar($room->room_cover)) {
                        continue;
                    }
                    $this->persist(
                        fn($path) => $room->update(['room_cover' => $path]),
                        $service,
                        'rooms',
                        $room->room_name,
                        $room->id,
                        "room#{$room->id}"
                    );
                }

                return true;
            });
    }

    /**
     * Covers both host agencies (type 1) and shipping agencies (type 2): the
     * shared 'agencies' table is queried directly to bypass per-type global
     * scopes and the SoftDeletes column is respected.
     */
}
