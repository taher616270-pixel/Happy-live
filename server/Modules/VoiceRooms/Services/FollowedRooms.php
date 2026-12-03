<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use App\Models\User;
use Illuminate\Support\Collection;

/** The rooms the people a user follows have open (moved here from the base user repository as it was). */
final class FollowedRooms
{
    public function of(int $userId): Collection
    {
        $followed = \Modules\Profile\Social\Api\Social::graph()->followedIds($userId);
        if ($followed === []) {
            return collect();
        }

        // one room per owner (his room), the newest follow first, only the rooms with people in them
        $owners = User::query()->whereIn('users.id', $followed)
            ->whereHas('ownerRoom', fn ($query) => $query->withoutProfileAppends()->where('count_room_socket', '!=', 0))
            ->with(['ownerRoom' => fn ($query) => $query->withoutProfileAppends()->with(['owner' => fn ($q) => $q->withoutProfileAppends()])])
            ->get()
            ->keyBy('id');

        return collect($followed)->map(fn ($id) => $owners->get($id)?->ownerRoom)->filter()->take(10)->values();
    }
}
