<?php

namespace Modules\Profile\Social\Services;

use App\Admin\Support\DashboardCardScope;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The dashboard's "Top Followers" card: the ten accounts with the most followers, narrowed to the countries the signed-in account may see.
 *
 * It answers an explicit list of what the card draws (id, name, the visible uid, avatar_url, followers_count) and nothing of the account row:
 * a country or region manager must not read another person's email, phone, push token, social ids, location or balances from a chart.
 */
final class TopFollowersCard
{
    public function __invoke(Request $request, DashboardCardScope $scope): JsonResponse
    {
        $users = $scope->constrain(app(EloquentSocialGraph::class)->withFollowerCount(User::query()->select('users.id', 'users.name', 'users.uid'))->with('profile'))
            ->orderByDesc('followers_count')
            ->orderBy('users.id')
            ->take(10)
            ->get()
            ->map(function ($user) {
                $avatar = \App\Support\Avatar::of($user);

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'uid' => $user->uid,
                    'avatar_url' => $avatar ? getImagePath($avatar) : asset('images/businessman-icon.jpg'),
                    'followers_count' => (int) $user->followers_count,
                ];
            })
            ->values();

        return response()->json($users);
    }
}
