<?php

namespace Modules\Profile\Social\Console;

use Modules\Profile\Social\Support\UserFollowHelper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecalcFollowCounters extends Command
{
    protected $signature = 'users:recalc-follow-counters {--chunk=1000 : Users per batch (smaller on a big client: each batch is one statement that locks its users rows)} {--dry-run : Count the users whose stored numbers differ from follows, write nothing}';

    protected $description = 'Recalculate users.number_of_fans / number_of_followings / number_of_friends from the follows table';

    public function handle()
    {
        $chunk = max(1, (int) $this->option('chunk'));
        $dry = (bool) $this->option('dry-run');

        $bounds = DB::table('users')->selectRaw('MIN(id) as min_id, MAX(id) as max_id')->first();
        if (!$bounds || $bounds->min_id === null) {
            $this->info('No users found.');
            return 0;
        }

        $corrected = 0;
        $from = (int) $bounds->min_id;
        $maxId = (int) $bounds->max_id;

        while ($from <= $maxId) {
            $to = $from + $chunk - 1;

            if ($dry) {
                $corrected += (int) (DB::selectOne("
                    SELECT COUNT(*) AS c FROM users u
                    WHERE u.id BETWEEN ? AND ?
                      AND (u.number_of_fans <> " . UserFollowHelper::fansSql('u') . "
                        OR u.number_of_followings <> " . UserFollowHelper::followingsSql('u') . "
                        OR u.number_of_friends <> " . UserFollowHelper::friendsSql('u') . ")
                ", [$from, $to])->c ?? 0);
            } else {
                $corrected += DB::update(
                    'UPDATE users u SET ' . UserFollowHelper::setSql('u') . ' WHERE u.id BETWEEN ? AND ?',
                    [$from, $to]
                );
            }

            $from = $to + 1;
        }

        $this->info($dry ? "Would correct {$corrected} users (dry run, nothing written)." : "Corrected {$corrected} users.");

        return 0;
    }
}
