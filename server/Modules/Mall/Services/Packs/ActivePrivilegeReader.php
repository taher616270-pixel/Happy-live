<?php

namespace Modules\Mall\Services\Packs;

use Modules\Mall\Services\Packs\ActivePrivileges;

use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Services\Wear\PackEligibility;

/**
 * THE reader of which privilege a user is wearing for each type (#607): frame 4, bubble 5, intro 6, anonymous 17,
 * colored name 18. my-data and every list of users read through it, so they cannot disagree.
 *
 * Two sources used to answer this question and did not agree: packs.is_used (my-data) and users.dress_N (the
 * lists of users). This reads packs only and never looks at dress_N, which stays a cache written by the one writer
 * (WearService).
 *
 * The rule, per (user, type): among the packs that are worn (is_used = 1) and still held (expire = 0 or in the
 * future, an unstarted pack with expire NULL is not held, and a pack that came with a VIP ends with that VIP: the
 * same PackEligibility::holdsItem as WearService::worn, so the two cannot disagree), the one worn
 * last wins. "Worn last" is COALESCE(worn_at, updated_at) descending, then id descending on a tie. worn_at is
 * stamped by WearService every time a pack is worn; a row nobody has worn since that column existed has it NULL
 * and falls back to updated_at, until the one-off unification script fills it. Owner decision B6: the last one
 * worn wins, in both directions. The id is only the tie-break, never the main key: an old pack worn again beats a
 * newer-id pack worn earlier.
 *
 * Types: 4 frame, 5 bubble, 6 intro, 12 wabble (its own slot, not the intro's), 17 anonymous, 18 colored name,
 * 28 profile frame.
 *
 * The cost is two queries for the whole crowd (the packs, then their wares), whatever the number of users or
 * types. It sets the result on each User model as the `activePrivileges` relation (a Collection of the winning
 * packs, wares loaded; empty for a user who wears nothing), so a resource that is handed the model finds it
 * already there and never lazy-loads.
 *
 * It answers "what is worn", not "what is owned": a privilege that is owned but switched off, such as an
 * anonymous pack with is_used 0, is absent here by design. Code that asks about ownership keeps using
 * UserPackHelper::hasPack().
 */
final class ActivePrivilegeReader
{
    public const DEFAULT_TYPES = [4, 5, 6, 7, 12, 17, 18, 28];

    public const RELATION = 'activePrivileges';

    /**
     * @param  iterable<User|int>  $users  models (the relation is set on them) or plain ids
     * @param  list<int>           $types
     */
    public static function for(iterable $users, ?array $types = null): ActivePrivileges
    {
        $types ??= self::DEFAULT_TYPES;
        $types = array_values(array_unique(array_map('intval', $types)));

        $models = [];
        $ids = [];
        foreach ($users as $user) {
            $id = $user instanceof User ? (int) $user->getKey() : (int) $user;
            if ($id <= 0) {
                continue;
            }
            $ids[$id] = $id;
            if ($user instanceof User) {
                $models[] = $user;
            }
        }

        $byUser = [];

        if ($ids !== [] && $types !== []) {
            $packs = Pack::query()
                ->whereIn('user_id', array_values($ids))
                ->whereIn('type', $types)
                ->where('is_used', 1)
                ->where(fn ($q) => $q->where('expire', 0)->orWhere('expire', '>=', now()->timestamp))
                ->orderByRaw('COALESCE(worn_at, updated_at) DESC')
                ->orderByDesc('id')
                ->with('ware')
                ->get();

            $vips = null;
            foreach ($packs as $pack) {
                $uid = (int) $pack->user_id;
                // ordered best first, so the first one held for a (user, type) is the winner
                if (isset($byUser[$uid][(int) $pack->type])) {
                    continue;
                }
                // the same "does it still hold its item" as WearService::worn: a pack that came with a VIP
                // ends with that VIP (deleted or over). The VIPs of the whole crowd are one query, and only
                // when a VIP pack is actually in the result.
                $parent = null;
                if ($pack->vip_user_id !== null) {
                    $vips ??= PackEligibility::validVipsForUsers(array_values($ids));
                    $parent = $vips[$uid] ?? [];
                }
                if (! PackEligibility::holdsItem($pack, false, $parent)) {
                    continue;
                }
                $byUser[$uid][(int) $pack->type] = $pack;
            }
        }

        $privileges = new ActivePrivileges($byUser, $types);

        foreach ($models as $model) {
            $model->setRelation(self::RELATION, $privileges->forUser((int) $model->getKey()));
        }

        return $privileges;
    }
}
