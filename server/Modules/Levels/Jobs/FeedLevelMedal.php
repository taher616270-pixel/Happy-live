<?php

namespace Modules\Levels\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Events\UserLevelChanged;
use Modules\Levels\Services\LevelMedals;

/** Tells the medals how far a user got on one ladder. It reads the level as it is when it runs (not the one of the event), so jobs that run late or twice give the same result. */
class FeedLevelMedal implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private int $userId, private string $levelKind)
    {
    }

    public function handle(LevelMedals $medals): void
    {
        if (! \App\Support\FeatureCalls::has('medals.add_progress')) {
            return;
        }
        $column = array_search($this->levelKind, UserLevelChanged::COLUMNS, true);
        $level = $column === false ? null : DB::table('users')->where('id', $this->userId)->value($column);
        if ($level !== null) {
            $medals->feed($this->userId, $this->levelKind, (int) $level);
        }
    }
}
