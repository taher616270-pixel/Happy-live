<?php

namespace Modules\Profile\Social\Services;

use App\Helpers\Common;
use App\Models\User;
use App\Support\UserInfoSections;
use App\Support\UserPayload;
use Illuminate\Support\Facades\Cache;
use App\Services\UserCounterServices;
use Modules\Profile\Social\Http\Resources\UserRelationsResource;
use Modules\Profile\Social\Jobs\FollowJob;
use Modules\Profile\Social\Repositories\FollowRepository;
use Modules\Profile\Social\Support\ListedVipIcons;
use Modules\Profile\Social\Support\UserFollowHelper;

/**
 * What a user does with the people around him: follow, unfollow, the lists (following, followers, friends, who follows me and I
 * do not follow back), who looked at my profile, and the people I may know. Moved out of UserService / ProfileService /
 * ProfileRepository unchanged (the answers, the order and the page sizes are the ones the app has always received).
 */
class RelationsService
{
    /** the dot a list clears when it is opened (UnreadSince): the follows I made (1), the follows that point at me (2), the new friends (3) */
    private const DOT_OF_THE_LIST = [1 => 'followers', 2 => 'followeds', 3 => 'friend'];

    public function __construct(
        private readonly FollowRepository $followRepository,
    ) {
    }

    public function followUser($request)
    {
        $userId = $request->user()->id;
        $followedUserId = $request->user_id;

        if ($userId == $followedUserId) {
            return Common::apiResponse(false, 'cant follow your self', null, 403);
        }

        $receiver = $this->followRepository->findUserById($followedUserId);
        if (! $receiver) {
            return Common::apiResponse(false, 'this user not found', null, 404);
        }

        // a block between the two, in either direction, ends the following and refuses a new one
        if (app(SocialBlockService::class)->exists((int) $userId, (int) $followedUserId)) {
            return Common::apiResponse(false, __('profile::api_responses.cannot_follow_blocked'), null, 403);
        }

        $follow = $this->followRepository->findFollow($userId, $followedUserId);
        if (! $follow) {
            $created = $this->followRepository->createFollow([
                'user_id' => $userId,
                'followed_user_id' => $followedUserId,
                'status' => 1,
            ]);
            // two taps at the same moment both found no row: only the one that wrote it tells the person (the other found it)
            if ($created->wasRecentlyCreated) {
                dispatch(new FollowJob($request->user(), $receiver))->onQueue('default');
            }
        } else {
            $this->followRepository->updateFollowStatus($follow, 1);
        }

        UserFollowHelper::updateCounts($request->user());
        UserFollowHelper::updateCounts($receiver);
        // both profiles, AFTER the recount (a request in between would cache the old numbers again), on a new follow and
        // on a re-follow alike
        Cache::forget("data_user_{$followedUserId}");
        Cache::forget("data_user_{$userId}");

        return Common::apiResponse(true, 'follow done', null, 200);
    }

    public function unFollowUser($request)
    {
        $auth = $request->user();
        $unFollower = User::query()->findOrFail($request->user_id);

        $this->followRepository->deleteFollow($auth->id, $unFollower->id);

        UserFollowHelper::updateCounts($auth);
        UserFollowHelper::updateCounts($unFollower);

        Cache::forget("data_user_{$unFollower->id}");
        Cache::forget("data_user_{$auth->id}");

        return Common::apiResponse(true, 'unFollow done', null, 200);
    }

    /**
     * @param  bool  $refresh  the app reads the list by itself (a push, the pull down of the menu page) and nobody looked at it: the red dot of
     *                         the list stays where it is. A read without it is the person opening the list, which clears the dot.
     */
    public function handleUserRelations($user, $type, $keyword, bool $refresh = false)
    {
        switch ($type) {
            case '1':
            case '2':
            case '3':
                if (! $refresh) {
                    (new UserCounterServices)->UpgradeDateForType($user, self::DOT_OF_THE_LIST[(int) $type]);
                }

                return Common::apiResponse(true, '', $this->list($user, $type, $keyword), 200);

            default:
                return Common::apiResponse(false, 'please select type', null, 422);
        }
    }

    public function list(User $user, $type = 1, $keyword = '')
    {
        $userId = $user->id;

        $with = UserInfoSections::relationsFor('relations_list', [
            'profile:id,user_id,avatar',
            'followedByAuthUser',
            'followerByAuthUser',
        ], ['user_id' => $userId]);

        if ($type == 1) {
            $users = $this->followRepository->getFollowing($user, $with, $keyword);
        } elseif ($type == 2) {
            $users = $this->followRepository->getFollowers($user, $with, $keyword);
        } elseif ($type == 3) {
            $users = $this->followRepository->getFriends($user, $with, $keyword);
        } else {
            $users = collect([]);
        }

        ListedVipIcons::preload($users->pluck('id'));
        [$vipsSenderImages, $vipsReceivedImages] = $this->levelBadges($users);

        UserRelationsResource::initializeData($vipsReceivedImages, $vipsSenderImages);

        return UserRelationsResource::collection($users);
    }

    /**
     * The people $target follows, as a visitor of his page sees them: the same rows as his own list, with the flags (do I follow him, does
     * he follow me) read for the signed-in user, and none of what is his alone (his chats and their unread counts).
     */
    public function followingOf(User $target, $keyword = '')
    {
        $with = UserInfoSections::relationsFor('relations_list', [
            'profile:id,user_id,avatar',
            'followedByAuthUser',
            'followerByAuthUser',
        ], ['user_id' => $target->id, 'for_visitor' => true]);

        $users = $this->followRepository->getFollowing($target, $with, $keyword);
        ListedVipIcons::preload($users->pluck('id'));
        [$vipsSenderImages, $vipsReceivedImages] = $this->levelBadges($users);
        UserRelationsResource::initializeData($vipsReceivedImages, $vipsSenderImages);

        return UserRelationsResource::collection($users);
    }

    /** @return array{0:mixed,1:mixed} the sender and the receiver level badges of the people on the page */
    public function levelBadges($people): array
    {
        return \App\Support\FeatureCalls::call('levels.list_badges', [collect(), collect()], $people);
    }

    /** who looked at my profile (the people I blocked, and who blocked me, are not in it); with $refresh the red dot of the visitors stays (see handleUserRelations) */
    public function visitors(User $user, $keyword = '', bool $refresh = false)
    {
        if (! $refresh) {
            (new UserCounterServices)->UpgradeDateForType($user, 'visitor');
        }

        $blockedUserIds = app(SocialBlockService::class)->idsAround((int) $user->id);
        $profileVisitors = $user->profileVisits()
            ->whereNotIn('visitor_id', $blockedUserIds)
            ->with(UserInfoSections::relationsFor('visitors_list', ['profile', 'followedByAuthUser'], ['user_id' => $user->id]))
            ->tap(fn ($q) => UserPayload::preload($q, 'follow_look'))
            ->when(trim((string) $keyword) !== '', fn ($q) => $q->fitterByUid($keyword))
            ->paginate(15);

        ListedVipIcons::preload($profileVisitors->pluck('id'));

        return [$profileVisitors, ...$this->levelBadges($profileVisitors)];
    }
}
