<?php

namespace Modules\Profile\Social\Support;

use App\Models\User;
use App\Support\UserPayload;
use Modules\Profile\Social\Services\EloquentProfileVisits;
use Modules\Profile\Social\Services\EloquentSocialGraph;

/**
 * The parts the social feature adds to the user resources (UserPayload): the numbers of fans / followings / friends, how the signed-in
 * user stands to this one, and how many people looked at the profile. The resources own the shape of their answer and the default
 * (zeros / false) for a server without the feature; they never name the follow rows or the ports.
 *
 *   social_relation  is_followed (this one follows me), is_follow (I follow this one), is_friend. ctx['only'] = the keys the screen shows
 *   screens()        number_of_fans, number_of_followings, number_of_friends and profile_visitors on my_data, user_v1 and user_v2 (a count the
 *                    query already loaded as followers_count / following_count is used as is; otherwise my_data and user_v2 count from the
 *                    follow rows and user_v1 reads the cached columns of users), and the profile visits' share of total_views
 */
final class UserPayloadParts
{
    public static function register(): void
    {
        UserPayload::register('social_relation', 'profile', fn (User $user, object $resource, array $ctx): array => self::relation($user, $ctx['only'] ?? null));

        UserPayload::share('total_views', 'profile', fn (int $userId): int => app(EloquentProfileVisits::class)->count($userId));
    }

    /** screen => the keys it adds (ProfileParts registers them with the other parts of the profile) */
    public static function screens(): array
    {
        $visitors = static fn (User $user): array => self::isThePerson($user) ? ['profile_visitors' => app(EloquentProfileVisits::class)->count((int) $user->id)] : [];
        $counts = static fn (User $user, ?object $resource, bool $live): array => self::counts($user, $resource ?? $user, $live);

        return [
            'my_data' => static fn (User $user, ?object $resource): array => [...$counts($user, $resource, true), ...$visitors($user)],
            'user_v1' => static fn (User $user, ?object $resource): array => [...$counts($user, $resource, false), ...self::relation($user, null), ...$visitors($user)],
            'user_v2' => static fn (User $user, ?object $resource): array => [...$counts($user, $resource, true), ...self::relation($user, null), ...$visitors($user)],
            'online_user' => static fn (User $user): array => self::relation($user, null),
            'user_search_v1' => static fn (User $user): array => self::relation($user, ['is_follow']),
        ];
    }

    /** the signed-in person is this user: followers, friends and visitors (and their numbers) are his alone, the people he follows are open */
    private static function isThePerson(User $user): bool
    {
        return (int) auth()->id() === (int) $user->id;
    }

    private static function counts(User $user, object $resource, bool $live): array
    {
        $all = self::allCounts($user, $resource, $live);

        return self::isThePerson($user) ? $all : ['number_of_followings' => $all['number_of_followings']];
    }

    private static function allCounts(User $user, object $resource, bool $live): array
    {
        if (! $live) {
            return [
                'number_of_fans' => $user->number_of_fans,
                'number_of_followings' => $user->number_of_followings,
                'number_of_friends' => $user->number_of_friends,
            ];
        }

        $counts = app(EloquentSocialGraph::class)->counts((int) $user->id);

        return [
            'number_of_fans' => $resource->followers_count ?? $counts['fans'],
            'number_of_followings' => $resource->following_count ?? $counts['followings'],
            'number_of_friends' => $counts['friends'],
        ];
    }

    /** @param list<string>|null $only */
    private static function relation(User $user, ?array $only): array
    {
        $graph = app(EloquentSocialGraph::class);
        $all = [
            'is_followed' => static fn () => $graph->isFollowing((int) $user->id, (int) auth()->id()),
            'is_follow' => static fn () => $graph->isFollowing((int) auth()->id(), (int) $user->id),
            'is_friend' => static fn () => $graph->isFriend((int) $user->id, (int) auth()->id()),
        ];
        $out = [];
        foreach ($only ?? array_keys($all) as $key) {
            $out[$key] = $all[$key]();
        }

        return $out;
    }
}
