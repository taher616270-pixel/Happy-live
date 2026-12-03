<?php

namespace Modules\Mall\Support;

use App\Models\User;
use App\Support\UserPayload;

/**
 * The look keys of the user answers (me, the user cards V1/V2, the found user, the mini card) and the profile frame / gold-id keys: the base
 * resources used to answer them themselves; each answer asks its screen's extras and the store answers. Same keys, same values; a base
 * without the store has none of them.
 */
final class UserResourceParts
{
    private const OWNER = 'mall';
    private const EMPTY_WORN = ['frame' => ['img1' => '', 'img2' => ''], 'bubble' => ['show_img' => ''], 'intro' => ['img1' => '', 'img2' => '', 'image_type' => '']];

    public static function register(): void
    {
        // the me answer: the look (frame, intro, bubble, wabble, speaking wave, coloured name) and the profile frame
        UserPayload::extend('my_data', self::OWNER, fn (User $user, $resource): array => [
            ...UserPayload::value($resource, 'my_look', $user, []),
            'profile_frame_id' => UserPayload::value($resource, 'profile_frame_id', $user, '0'),
        ]);
        // the shown user: the packs he holds
        UserPayload::extend('show_user', self::OWNER, fn (User $user, $resource): array => ['pack' => UserPayload::value($resource, 'user_packs_list', $user, [])]);
        // the short user (the card line of a list): what the user wears, as the base resource used to spread it
        UserPayload::extend('short_user', self::OWNER, fn (User $user, $resource): array => UserPayload::value($resource, 'worn_pack', $user, []));
        // the user card V1: what the user wears, the profile frame and the gold-id flag
        UserPayload::extend('user_v1', self::OWNER, fn (User $user, $resource): array => [
            ...UserPayload::value($resource, 'worn_look', $user, []),
            'profile_frame' => $user->profile_frame,
            'profile_frame_id' => $user->profile_frame_id ?? '',
            'is_gold_id' => false,
        ]);
        // the user card V2: the raw frame / bubble / intro wares decide between img2 and img1
        UserPayload::extend('user_v2', self::OWNER, function (User $user, $resource): array {
            $worn = UserPayload::value($resource, 'worn_look_v2', $user, self::EMPTY_WORN);
            $frame = $worn['frame']['img2'] ?? $worn['frame']['img1'];
            $bubble = $worn['bubble']['show_img'];
            $intro = $worn['intro']['img2'] ?? $worn['intro']['img1'];

            return [
                'frame' => $frame,
                'intro' => $intro,
                'intro_type' => $worn['intro']['image_type'],
                'bubble' => $bubble,
                'bubble_id' => $bubble != '' ? $user->dress_2 : 0,
                'frame_id' => $frame != '' ? @$user->dress_1 : 0,
                'intro_id' => $intro != '' ? @$user->dress_3 : 0,
                'profile_frame' => $user->profile_frame,
                'profile_frame_id' => $user->profile_frame_id,
                'is_gold_id' => false,
            ];
        });
        // the found user (v1 search) wears a frame and carries the gold-id flag (users.is_gold_id, a column of this feature)
        UserPayload::extend('user_search_v1', self::OWNER, function (User $user, $resource): array {
            $worn = UserPayload::value($resource, 'worn_look_v2', $user, self::EMPTY_WORN);

            return ['frame' => $worn['frame']['img2'] ?: $worn['frame']['img1'], 'is_gold_id' => (bool) @$user->is_gold_id];
        });
        UserPayload::extend('search_user', self::OWNER, fn (User $user): array => ['is_gold_id' => (bool) @$user->is_gold_id]);
        UserPayload::extend('mini_user', self::OWNER, function (User $user, $resource): array {
            $worn = UserPayload::value($resource, 'worn_look_v2', $user, self::EMPTY_WORN);

            return ['frame' => $worn['frame']['img2'] ?: $worn['frame']['img1'], 'frame_id' => @$user->dress_1];
        });
    }
}
