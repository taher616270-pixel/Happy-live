<?php

namespace Modules\VoiceRooms\Domain\Repositories;

use App\Models\User;

/**
 * The users of a room's list (the admins on stage, then the other visitors): moved here from the base's UserRepository, which no longer
 * knows rooms. The parts other features add to each card are asked by name (nothing registered = the plain list).
 */
class RoomUsersRepository
{
    public function usersRoom($roomAdminActive)
    {
        $users = User::withoutProfileAppends()->select(['*'])->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'));
        // the membership part, asked by name (nothing registered = the plain list): each person's highest running level, his rows, and the list ordered by that level
        $users = \App\Support\UserExtensions::applyScope($users, 'roomMembers');
        // the store's part, asked by name (nothing registered = the plain list): the packs the room cards draw (types 4, 18, 5, 17) with the worn frame
        $users = \App\Support\UserExtensions::applyScope($users, 'roomListPacks');
        // the store dropped roomListPacks: the packs with their wares in one read each for the whole list
        $users = \App\Support\UserPayload::preload($users, 'user_items');

        // who entered anonymously (VIP privilege 17) is left out of the list; `holders` preloads EVERY id of the list in one read, so the cost does not grow with the people
        $anonymous = \Modules\VoiceRooms\Support\VipRoomPrivileges::holders($roomAdminActive, \Modules\VoiceRooms\Support\VipRoomPrivileges::ANONYMOUS_ENTRY);

        return $users->whereIn('users.id', $roomAdminActive)->when($anonymous !== [], fn ($q) => $q->whereNotIn('users.id', $anonymous));
    }

    public function anotherUserRoom($roomVisitorArray, $limit, $offset)
    {
        return $this->usersRoom($roomVisitorArray)->limit($limit)->offset($offset)->get();
    }
}
