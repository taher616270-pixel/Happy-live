<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support;

use Modules\Profile\PersonalData\Entities\Country;
use App\Models\User;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomVisitor;

/**
 * The relations the voice rooms add to the base's User and Country models (the base models name no room class). Registered from the
 * rooms provider; Config/null_relations.php holds their "nothing related" twins for a base without the feature.
 */
final class UserRoomRelations
{
    public static function register(): void
    {
        // the rooms a user owns
        User::resolveRelationUsing('rooms', fn (User $u) => $u->hasMany(Room::class, 'uid'));
        User::resolveRelationUsing('ownerRoom', fn (User $u) => $u->hasOne(Room::class, 'uid', 'id'));
        User::resolveRelationUsing('myroom', fn (User $u) => $u->hasOne(Room::class, 'uid', 'id'));
        User::resolveRelationUsing('ownerAudioRoom', fn (User $u) => $u->hasOne(Room::class, 'uid', 'id')->where('type', 'audio'));

        // the room the user is in now (now_room_uid is a rooms.id) and that room's owner
        User::resolveRelationUsing('room', fn (User $u) => $u->hasOne(Room::class, 'id', 'now_room_uid'));
        User::resolveRelationUsing('nowRoom', fn (User $u) => $u->hasOne(Room::class, 'id', 'now_room_uid'));
        User::resolveRelationUsing('nowAudioRoom', fn (User $u) => $u->hasOne(Room::class, 'id', 'now_room_uid')->where('type', 'audio'));
        User::resolveRelationUsing('nowRoomOwner', fn (User $u) => $u->hasOneThrough(User::class, Room::class, 'id', 'id', 'now_room_uid', 'uid'));
        User::resolveRelationUsing('roomVisitors', fn (User $u) => $u->hasMany(RoomVisitor::class, 'user_id'));

        // the rooms of the users of a country
        Country::resolveRelationUsing('rooms', fn (Country $c) => $c->hasManyThrough(Room::class, User::class, 'country_id', 'uid'));

        // a user who is deleted for good takes the room he owns with him
        \Illuminate\Support\Facades\Event::listen(\App\Events\Users\UserDeleting::class, function (\App\Events\Users\UserDeleting $event): void {
            if ($event->hard) {
                Room::where('uid', $event->userId)->delete();
            }
        });
    }
}
