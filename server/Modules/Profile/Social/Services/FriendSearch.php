<?php

namespace Modules\Profile\Social\Services;

use App\Contracts\DisplayId;
use App\Support\IdSearch;
use App\Support\UserPayload;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Support\UserInfoSections;

/** The search of my friends (people who accepted each other's request) by name or number, with what the chat list shows next to each. */
final class FriendSearch
{
    public function __construct(private readonly EloquentSocialGraph $graph)
    {
    }

    public function forUser(int $userId, ?string $keywords = null, int $perPage = 10, int $currentPage = 1): LengthAwarePaginator
    {
        $usersQuery = $this->graph->friendsOf($userId);

        if ($keywords) {
            // by name, by the public uid, and by a special id the friend wears or changed away from (the DisplayId port; empty without the add-on); never by the internal users.id
            $special = app(DisplayId::class)->userIdsMatching($keywords);
            $usersQuery->where(function ($q) use ($keywords, $special) {
                $q->where('name', 'like', IdSearch::containsText($keywords))
                    ->orWhere('uid', 'like', IdSearch::contains($keywords))
                    ->when($special !== [], fn ($w) => $w->orWhereIn('users.id', $special));
            });
        }

        return $usersQuery->tap(fn ($q) => UserPayload::preload($q, 'chat_list_packs'))
            ->with(UserInfoSections::relationsFor('friend_search', ['profile', 'country'], ['user_id' => $userId]))
            ->paginate($perPage, ['*'], 'page', $currentPage);
    }
}
