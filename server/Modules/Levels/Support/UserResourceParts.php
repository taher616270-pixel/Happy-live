<?php

namespace Modules\Levels\Support;

use App\Models\User;
use Modules\Levels\Support\NextLevel;
use App\Support\UserPayload;

/** The level keys of the user answers (me, the user cards V1/V2, the found user, the panel's user): the base resources built them themselves; same values, no level keys without this feature. */
final class UserResourceParts
{
    public static function register(): void
    {
        UserPayload::extend('my_data', 'levels', function (User $user): array {
            $next = NextSenderLevelInfo::of($user);

            return ['level' => [
                'receiver_img' => $user->receiverLevel?->img ?? '',
                'receiver_level' => (int) $user->total_received_level,
                'next_receiver_level' => NextLevel::of(1, (int) $user->total_received_level),
                'sender_img' => $user->senderLevel?->img ?? '',
                'sender_level' => intval($user->senderLevel?->level),
                'next_sender_level' => $next['next_level'],
                'remaining_to_next_level' => $next['remaining_exp_ratio'],
                'sender_per' => \Modules\Levels\Support\LevelCenter::per($user),
            ]];
        });
        // the diamonds a user has received (users.total_diamond_received, a column of this feature) show on the user cards
        UserPayload::extend('user_v1', 'levels', fn (User $user): array => [
            'diamonds' => $user->total_diamond_received ?: 0,
            'level' => [
                'receiver_img' => $user->receiverLevel?->img ?? '',
                'sender_img' => $user->senderLevel?->img ?? '',
                'sender_level' => intval($user->senderLevel?->level),
            ],
        ]);
        UserPayload::extend('user_v2', 'levels', fn (User $user): array => [
            'diamonds' => @$user->total_diamond_received ?: 0,
            'level' => \Modules\Levels\Support\LevelCenter::v2($user),
        ]);
        UserPayload::extend('user_search_v1', 'levels', fn (User $user): array => ['level' => [
            'receiver_img' => $user->receiverLevel?->img,
            'sender_img' => $user->senderLevel?->img,
        ]]);
        // the found user of the paged search (GET search): the two images and the two levels of the id
        UserPayload::extend('user_search_page', 'levels', fn (User $user): array => ['level' => \Modules\Levels\Support\LevelCenter::byId($user->id)]);
        UserPayload::extend('search_user', 'levels', fn (User $user): array => ['level' => \Modules\Levels\Support\LevelCenter::search($user)]);
        UserPayload::extend('show_user', 'levels', fn (User $user): array => [
            'total_sender_level' => $user->sender_level,
            'total_received_level' => $user->received_level,
            'Level' => \Modules\Levels\Support\LevelCenter::center($user)['sender_level'],
            'worth' => \Modules\Levels\Support\LevelCenter::center($user)['receiver_level'],
        ]);
    }
}
