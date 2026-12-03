<?php

namespace Modules\Moment\Console;

use Illuminate\Console\Command;
use Modules\Moment\Services\MomentScores;

class RescoreMomentsCommand extends Command
{
    protected $signature = 'moments:rescore';

    protected $description = 'Renew the points and the score of the recent moments (the score falls with the age) and count their counters again';

    public function handle(MomentScores $scores): int
    {
        $since = $scores->windowStart();
        $this->info('Moments rescored: ' . ($since === null ? 0 : $scores->rescore($since)));

        return self::SUCCESS;
    }
}
