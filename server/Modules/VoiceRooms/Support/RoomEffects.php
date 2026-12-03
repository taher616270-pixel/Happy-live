<?php

namespace Modules\VoiceRooms\Support;

use App\Models\User;
use App\Models\UserSetting;
use App\Support\UserPayload;
use App\Support\EffectSwitches;
use Modules\VoiceRooms\Http\Resources\Api\V1\ShowUserSettingResource;

/**
 * The room-effect switches of a person: columns of his user_settings row, each owned by the feature it switches (the gifts' animation, the store's entrance,
 * the banners' announcement: they register in App\Support\EffectSwitches and declare the column in their Database/user-settings-columns.json). This feature
 * answers them as `change_room_effect` in the user answers and flips one on POST change-room-effect.
 */
final class RoomEffects
{
    public static function register(): void
    {
        // a user with no settings row yet answers every effect ON (the column defaults)
        User::resolveRelationUsing('userDataSetting', fn (User $user) => $user->hasOne(UserSetting::class, 'user_id')
            ->withDefault(EffectSwitches::defaults()));

        UserPayload::extend('my_data', 'voice_rooms_effects', fn (User $user): array => [
            'change_room_effect' => new ShowUserSettingResource($user->userSetting ?? new UserSetting(['user_id' => $user->id] + EffectSwitches::defaults())),
        ]);
        UserPayload::extend('user_v1', 'voice_rooms_effects', fn (User $user): array => [
            'change_room_effect' => new ShowUserSettingResource($user->userDataSetting),
        ]);
        UserPayload::extend('user_v2', 'voice_rooms_effects', fn (User $user): array => [
            'change_room_effect' => new ShowUserSettingResource(UserSetting::firstOrCreate(['user_id' => $user->id], EffectSwitches::defaults())),
        ]);
    }

    /** the caller's settings row with one effect flipped (the row is made when he has none) */
    public static function flip(int $userId, string $key): UserSetting
    {
        // the only switches of user_settings a person flips for himself; every other column is the panel's
        if (! EffectSwitches::has($key)) {
            throw new \InvalidArgumentException('not a room-effect switch');
        }
        $setting = UserSetting::firstOrCreate(['user_id' => $userId], EffectSwitches::defaults());
        $setting->$key = ! $setting->$key;
        $setting->save();

        return $setting;
    }
}
