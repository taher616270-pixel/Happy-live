<?php

declare(strict_types=1);

namespace Modules\Levels\Console;

use App\Support\FeatureCalls;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Events\UserLevelChanged;
use Modules\Levels\Services\LevelMedals;

/**
 * Gives every user who is already on a level the progress of the two level medal kinds, once. Safe to run again (it adds only the difference
 * between the stored level and what was already told) and in chunks. Run it after the migration, and again if the medals feature was installed later.
 */
class FeedLevelMedals extends Command
{
    protected $signature = 'levels:feed-medals {--chunk=500}';

    protected $description = 'Tell the medals the level each user is on now (idempotent, chunked)';

    public function handle(LevelMedals $medals): int
    {
        if (! FeatureCalls::has('medals.add_progress')) {
            $this->warn('The medals feature is not installed: nothing was done (run this again after it is).');

            return self::SUCCESS;
        }
        $fed = 0;
        $users = 0;
        DB::table('users')->where(fn ($q) => $q->where('sender_level', '>', 0)->orWhere('received_level', '>', 0))
            ->select('id', 'sender_level', 'received_level')->orderBy('id')
            ->chunkById(max(1, (int) $this->option('chunk')), function ($rows) use ($medals, &$fed, &$users) {
                foreach ($rows as $row) {
                    $users++;
                    $fed += (int) $medals->feed((int) $row->id, UserLevelChanged::KIND_SENDER, (int) $row->sender_level);
                    $fed += (int) $medals->feed((int) $row->id, UserLevelChanged::KIND_RECEIVED, (int) $row->received_level);
                }
            });
        $this->info("users read: {$users}, kinds fed: {$fed}");

        return self::SUCCESS;
    }
}
