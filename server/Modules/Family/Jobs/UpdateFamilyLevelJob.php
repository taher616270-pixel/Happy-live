<?php

namespace Modules\Family\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Family\Services\FamilyGiftLevels;

/** The old name App\Jobs\UpdateFamilyLevelJob stays a class alias, for jobs already queued. */
class UpdateFamilyLevelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $receivedUsers;
    public $totalCoinsPerUser;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($receivedUsers, $totalCoinsPerUser)
    {
        // $this->receivedUsers must be an Eloquent Collection or Array
        $this->receivedUsers = $receivedUsers;
        $this->totalCoinsPerUser = $totalCoinsPerUser;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(FamilyGiftLevels $levels)
    {
        $levels->forReceivers(
            $this->receivedUsers,
            $this->totalCoinsPerUser
        );
    }
}
