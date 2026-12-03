<?php

namespace Modules\Profile\Social\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Profile\Social\Services\EloquentProfileVisits;

class UserVisitJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    // protected, not private: a payload queued under the old class name (App\Jobs\UserVisitJob) must still fill these two
    public function __construct(protected int $authId, protected int $userId)
    {
    }

    /**
     * Execute the job: the one rule of a visit (EloquentProfileVisits::visit).
     */
    public function handle(): void
    {
        $users = User::select(['id', 'name', 'notification_id', 'lan'])->with('profile:id,user_id,avatar')->whereIn('id', [$this->userId, $this->authId])->get();

        $user = $users->where('id', $this->userId)->first();
        $auth = $users->where('id', $this->authId)->first();

        if (! $auth || ! $user) {
            return;
        }

        app(EloquentProfileVisits::class)->visit($auth, $user);
    }
}
