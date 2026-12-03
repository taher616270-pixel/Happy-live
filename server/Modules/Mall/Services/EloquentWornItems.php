<?php

declare(strict_types=1);

namespace Modules\Mall\Services;

use Modules\Mall\Enums\WareType;
use Modules\Mall\Models\Pack;
use Modules\Mall\Services\Packs\PackAccessService;

/**
 * Who wears an item of a type, over the packs table; the store's UserPayload part 'worn_item_flags' answers with it. has() is the question PackAccessService::hasInPack asks and
 * hasMany() the one query ColorNamePacks::prefetch used to run: same predicates (type, is_used when asked, expire 0 or in the future).
 */
final class EloquentWornItems
{
    /**
     * The answer for a list of users. One user asked on its own ($single) is answered the way PackAccessService::hasInPack always answered it, a
     * page the way the one prefetch query did: the two have never been the same predicate, and the answers must not change.
     *
     * @param list<int> $ids
     * @return array<int,bool>
     */
    public function flags(array $ids, int $type, bool $onlyUsed, bool $single = false): array
    {
        if ($single && count($ids) === 1) {
            return [(int) $ids[0] => $this->has((int) $ids[0], $type, $onlyUsed)];
        }

        return $this->hasMany($ids, $type, $onlyUsed);
    }

    public function has(int $userId, int $type, bool $onlyUsed = false): bool
    {
        return PackAccessService::hasInPack($userId, $type, $onlyUsed);
    }

    public function hasMany(array $userIds, int $type, bool $onlyUsed = false): array
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        $worn = array_fill_keys($ids, false);

        if ($ids === []) {
            return $worn;
        }

        $query = Pack::query()
            ->whereIn('user_id', $ids)
            ->where('type', $type)
            ->where(fn ($q) => $q->where('expire', 0)->orWhere('expire', '>=', now()->timestamp));

        if ($onlyUsed) {
            $query->where('is_used', 1);
        }

        foreach ($query->pluck('user_id')->all() as $id) {
            $worn[(int) $id] = true;
        }

        return $worn;
    }
}
