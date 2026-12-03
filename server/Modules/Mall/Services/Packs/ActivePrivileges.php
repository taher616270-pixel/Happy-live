<?php

namespace Modules\Mall\Services\Packs;

use Modules\Mall\Services\Packs\ActivePrivilegeReader;

use Modules\Mall\Models\Pack;
use Illuminate\Support\Collection;

/**
 * The privileges a set of users are wearing right now, as ActivePrivilegeReader::for() found them: for each
 * (user, type) the one pack that wins, with its ware already loaded. Reading from it never queries.
 */
final class ActivePrivileges
{
    /**
     * @param  array<int, array<int, Pack>>  $byUser  userId => [type => winning pack]
     * @param  list<int>                     $types   the types that were asked for
     */
    public function __construct(private readonly array $byUser, private readonly array $types)
    {
    }

    /** The pack worn for this type, or null: not worn, expired, or the type was not asked for. */
    public function pack(int $userId, int $type): ?Pack
    {
        return $this->byUser[$userId][$type] ?? null;
    }

    public function ware(int $userId, int $type): ?\Illuminate\Database\Eloquent\Model
    {
        return $this->pack($userId, $type)?->ware;
    }

    /** @return Collection<int, Pack> every winning pack of one user (one per type) */
    public function forUser(int $userId): Collection
    {
        return collect(array_values($this->byUser[$userId] ?? []));
    }

    /** @return list<int> */
    public function types(): array
    {
        return $this->types;
    }
}
