<?php

namespace Modules\Profile\Social\Jobs;

use App\Models\UserCounter;
use Carbon\Carbon;
use Modules\Profile\Social\Entities\Follow;
use Modules\Profile\Social\Events\UserFollowed;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Services\UserCounterServices;

class FollowJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // protected, not private: a payload queued under the old class name (App\Jobs\FollowJob) must still fill these two
    protected $receiver;
    protected $user;

    public function __construct($user, $receiver)
    {
        $this->user = $user;
        $this->receiver = $receiver;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $user_id = $this->user->id;
        $user_id2 = $this->receiver->id;
        event(new UserFollowed($user_id, $user_id2));
        event('social.followed', [$user_id, $user_id2]);
        app(\Modules\Profile\Social\Services\SocialNotifier::class)->follow($this->receiver, $this->user);
        $this->startTheDotOfNewFollowers();
        (new UserCounterServices)->eventUser($this->receiver, 'follow', 1);
    }

    /**
     * The dot of new followers counts the follows newer than the person's mark, and a person with no mark has no dot at all: the
     * first follow gives him the mark, one second before itself. A mark he already has stays where it is (only opening the list of
     * his followers moves it): a follow that moved it to now() made every new follower older than the mark, so the dot was always 0.
     */
    private function startTheDotOfNewFollowers(): void
    {
        if (UserCounter::query()->where('user_id', $this->receiver->id)->where('type', 'followeds')->exists()) {
            return;
        }
        $at = Follow::query()->where('user_id', $this->user->id)->where('followed_user_id', $this->receiver->id)->value('created_at');
        (new UserCounterServices)->UpgradeDateForType($this->receiver, 'followeds', Carbon::parse($at ?? now())->subSecond());
    }
}
