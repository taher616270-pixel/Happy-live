<?php

namespace Modules\Profile\Social\Providers;

use Modules\Profile\Social\Api\ProfileVisits;
use Modules\Profile\Social\Api\SocialGraph;
use App\Events\Users\UserDeleted;
use App\Events\Users\ProfileOpened;
use Modules\Profile\Social\Events\UserBlocked;
use App\Events\Users\UserDeleting;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Profile\Social\Console\RecalcFollowCounters;
use Modules\Profile\Social\Jobs\FollowJob;
use Modules\Profile\Social\Jobs\SendNotificationToAllFollowers;
use Modules\Profile\Social\Jobs\UserVisitJob;
use Modules\Profile\Social\Listeners\ClearFollowsBetweenBlockedPair;
use Modules\Profile\Social\Listeners\RecordProfileVisit;
use Modules\Profile\Social\Listeners\RecountFollowersAroundDeletedUser;
use Modules\Profile\Social\Services\EloquentProfileVisits;
use Modules\Profile\Social\Services\EloquentSocialGraph;
use Modules\Profile\Social\Services\UnreadSince;
use Modules\Profile\Social\Support\UserPayloadParts;
use Modules\Profile\Social\Support\UserRelations;

/**
 * Follow, friends and profile visitors.
 *
 * What it plugs into the base: the two ports the base asks (SocialGraph: who follows whom; ProfileVisits: who looked at a profile),
 * the user relations it owns, the base's user events (an account was deleted; a person was blocked), and the unread-dot
 * counters of the follow lists. A server without it never loads this provider: the base binds the Null ports and fires its events
 * to nobody.
 */
class SocialServiceProvider extends ServiceProvider
{
    /** the most ids `social.followed_of` returns */
    public const FOLLOWED_OF_MAX = 500;

    /** the job names of every place the jobs lived before: still in queue payloads and failed_jobs rows of live servers */
    private const LEGACY_JOBS = [
        'App\\Jobs\\FollowJob' => FollowJob::class,
        'App\\Jobs\\UserVisitJob' => UserVisitJob::class,
        'App\\Jobs\\SendNotificationToAllFollowers' => SendNotificationToAllFollowers::class,
        'Modules\\Social\\Jobs\\FollowJob' => FollowJob::class,
        'Modules\\Social\\Jobs\\UserVisitJob' => UserVisitJob::class,
        'Modules\\Social\\Jobs\\SendNotificationToAllFollowers' => SendNotificationToAllFollowers::class,
    ];

    public function register(): void
    {
        $this->app->bind(SocialGraph::class, EloquentSocialGraph::class);
        $this->app->bind(ProfileVisits::class, EloquentProfileVisits::class);

        // jobs queued or failed before the classes moved into the module carry the old names in their payload; they must still run
        // and still be replayed by queue:retry
        foreach (self::LEGACY_JOBS as $old => $new) {
            if (! class_exists($old, false)) {
                class_alias($new, $old);
            }
        }
    }

    public function boot(): void
    {
        // the followers' figures of the dashboard's Overview: this feature's section, not the base's users section
        \App\Admin\Support\PanelSlots::register('dashboard.section', 'social', 'profile', ['label' => 'Social', 'icon' => 'fa-heart', 'view' => 'profile::social.top_followers_table', 'order' => 30]);

        if ($this->app->runningInConsole()) {
            $this->commands([RecalcFollowCounters::class]);
        }

        UserRelations::register();
        UserPayloadParts::register();

        Event::listen(UserDeleting::class, [RecountFollowersAroundDeletedUser::class, 'handleDeleting']);
        Event::listen(UserDeleted::class, [RecountFollowersAroundDeletedUser::class, 'handleDeleted']);
        Event::listen(UserBlocked::class, [ClearFollowsBetweenBlockedPair::class, 'handle']);
        // a block ends the friend requests waiting between the two
        Event::listen(UserBlocked::class, fn (UserBlocked $event) => app(\Modules\Profile\Social\Services\FriendRequestService::class)->cancelBetween($event->blockerId, $event->blockedId));
        // the profile screens say a profile was opened; the visit is kept here
        Event::listen(ProfileOpened::class, [RecordProfileVisit::class, 'handle']);

        // the dashboard's Top Followers card and its data endpoint (`statistics/top-followers`): the base draws none of it
        \App\Admin\Support\PanelSlots::register('dashboard.card', 'getTopFollowers', 'profile', [
            'uri' => 'statistics/top-followers',
            'handler' => fn (\Illuminate\Http\Request $request, \App\Admin\Support\DashboardCardScope $scope) => app(\Modules\Profile\Social\Services\TopFollowersCard::class)($request, $scope),
            'permission' => 'browse-dashboard',
            // the owner's decision: a country and a region manager see the statistics of their own area (the card answers an explicit field list)
            'portals' => ['admin', 'country', 'region'],
            'ttl' => 120,
        ]);

        // the social block hides the two profiles from each other (the base asks the gate of the context, not this feature)
        \App\Support\AccessGates::register('profile', 'profile.view', fn (int $viewer, int $owner): bool => app(\Modules\Profile\Social\Services\SocialBlockService::class)->exists($viewer, $owner));
        // and shuts the direct-message door between them (the chat asks the context `dm.open`; true = deny, either direction)
        \App\Support\AccessGates::register('profile', 'dm.open', fn (int $caller, int $other): bool => app(\Modules\Profile\Social\Services\SocialBlockService::class)->exists($caller, $other));
        // and hides the people around a block from that user's search
        \App\Support\SearchFilters::register('profile', fn (int $userId): array => app(\Modules\Profile\Social\Services\SocialBlockService::class)->idsAround($userId));
        Event::listen(UserDeleting::class, function (UserDeleting $event): void {
            if ($event->hard) {
                \Modules\Profile\Social\Entities\SocialBlock::where('user_id', $event->userId)->orWhere('from_uid', $event->userId)->delete();
                \Modules\Profile\Social\Entities\FriendRequest::where('sender_id', $event->userId)->orWhere('receiver_id', $event->userId)->delete();
                \Modules\Profile\Social\Entities\Friendship::of($event->userId)->delete();
            }
        });

        // the names other features ask by (FeatureCalls): the friends as a User query, whether two are friends, and whether one follows the other
        \App\Support\FeatureCalls::register('social.friends_of', 'profile', fn (int $userId) => app(\Modules\Profile\Social\Api\SocialGraph::class)->friendsOf($userId));
        // the people the user follows, newest first, at most FOLLOWED_OF_MAX ids in one read (the live-streams "Follow" tab asks it)
        \App\Support\FeatureCalls::register('social.followed_of', 'profile', fn (int $userId): array => app(\Modules\Profile\Social\Api\SocialGraph::class)->followedIds($userId, self::FOLLOWED_OF_MAX));
        \App\Support\FeatureCalls::register('social.is_friend', 'profile', fn (int $a, int $b): bool => app(\Modules\Profile\Social\Api\SocialGraph::class)->isFriend($a, $b));
        \App\Support\FeatureCalls::register('social.is_following', 'profile', fn (int $userId, int $otherId): bool => app(\Modules\Profile\Social\Api\SocialGraph::class)->isFollowing($userId, $otherId));

        // the ONE person-to-person block of the app (a chat button asks these names; true/false, never a throw for a bad id):
        // block_user(who, whom) / unblock_user(who, whom) / is_blocked(a, b) (a block in EITHER direction)
        \App\Support\FeatureCalls::register('profile.block_user', 'profile', function (int $userId, int $blockedId): bool {
            try {
                app(\Modules\Profile\Social\Services\SocialBlockService::class)->add($userId, $blockedId);

                return true;
            } catch (\DomainException) {
                return false;
            }
        });
        \App\Support\FeatureCalls::register('profile.unblock_user', 'profile', function (int $userId, int $blockedId): bool {
            app(\Modules\Profile\Social\Services\SocialBlockService::class)->remove($userId, $blockedId);

            return true;
        });
        \App\Support\FeatureCalls::register('profile.is_blocked', 'profile', fn (int $a, int $b): bool => app(\Modules\Profile\Social\Services\SocialBlockService::class)->exists($a, $b));
        // everybody around a block of that person, either direction (one query; a chat status for up to 5000 contacts asks this once)
        \App\Support\FeatureCalls::register('profile.blocked_ids', 'profile', fn (int $userId): array => app(\Modules\Profile\Social\Services\SocialBlockService::class)->idsAround($userId));

        // the unread-counter registry (UnreadCounters) answers these dots by type: they appear in the app's counters only with this feature
        foreach (['followers', 'followeds', 'friend', 'visitor'] as $type) {
            app()->make(\App\Support\Counters\UnreadCounters::class)->register($type, fn (\App\Models\User $user, $since): int => UnreadSince::count($type, $user, $since));
        }
    }
}
