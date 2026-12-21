<?php

namespace Modules\GamesUtd\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Services\GamesVisibility;
use Modules\GamesUtd\Support\UnlockConditions;

/**
 * Opens the games for good for every user who meets a registered condition today. Run it once, after the features
 * that register conditions are installed; a second run opens nothing that is already open.
 */
class BackfillGamesUnlocks extends Command
{
    protected $signature = 'games:unlock-backfill {--dry-run : count who would be opened, write nothing} {--chunk=1000}';

    protected $description = 'Open the games for good for every user who meets a registered unlock condition today (one-off)';

    public function handle(GamesVisibility $visibility): int
    {
        if (UnlockConditions::all() === []) {
            $this->warn('No feature has registered an unlock condition: nothing to open.');

            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');
        $opened = 0;
        DB::table('users')
            ->leftJoin('f_games__unlocks', 'f_games__unlocks.user_id', '=', 'users.id')
            ->whereNull('f_games__unlocks.id')
            ->select('users.id')
            // By id, not by offset: the rows this loop writes leave the whereNull set, and an offset chunk would skip
            // others.
            ->chunkById(max(1, (int) $this->option('chunk')), function ($rows) use ($visibility, $dry, &$opened) {
                foreach ($rows as $row) {
                    $met = UnlockConditions::firstMet((int) $row->id);
                    if ($met === null) {
                        continue;
                    }
                    $opened++;
                    if (! $dry) {
                        $visibility->unlock((int) $row->id, $met);
                    }
                }
            }, 'users.id', 'id');

        $this->info(($dry ? 'would open ' : 'opened ') . $opened . ' user(s)');

        return self::SUCCESS;
    }
}
