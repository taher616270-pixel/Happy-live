<?php

namespace Modules\VoiceRooms\Services;

use App\Models\User;

/** The pickers the panel offers to choose the owner of a voice room (api/search/users7). Moved as it was from the base UserSearchRepository. */
class RoomOwnerSearch
{
    public function searchAudioOwnerWithPage($key, $page, $perPage)
    {
        return User::selectRaw('concat(name, " - ", '.\App\Support\Identity\UserNumber::column().') as name, id')->whereDoesntHave('ownerAudioRoom')
            ->where(function ($query) use ($key) {
                $query->where('name', 'like', \App\Support\IdSearch::containsText($key))
                    ->orWhere(\App\Support\Identity\UserNumber::column(), 'like', \App\Support\IdSearch::contains($key))
                    ->orWhere('id', 'like', \App\Support\IdSearch::contains($key))->orWhereIn('id', \App\Support\Identity\IdentityMethods::resolve((string) $key));
            })
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }
}
