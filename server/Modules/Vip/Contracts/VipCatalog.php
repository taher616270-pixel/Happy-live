<?php

declare(strict_types=1);

namespace Modules\Vip\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * P-vip (ports backlog): the VIP tiers (OVip rows) as plain data, for the base screens that only need to list or look up a tier.
 * The VIP feature binds its implementation; with no VIP feature the base binds App\Support\Null\NullVipCatalog (nothing).
 *
 * Row shape everywhere: ['id' => int, 'name' => string, 'level' => int].
 *
 * A screen that lists the tiers in a grid or shows a tier's name and picture on a reward row asks for the model (model()) and the
 * relation (relation()) here, so it never names the VIP class.
 */
interface VipCatalog
{
    /** is the VIP feature on this server (a server with it and no tier yet is still "installed") */
    public function installed(): bool;

    /** @return list<array{id:int,name:string,level:int}> */
    public function all(): array;

    /** @return array{id:int,name:string,level:int}|null */
    public function find(int $id): ?array;

    /** a fresh tier model, for a grid or a form built on the tiers; without the VIP feature it throws (no screen can be reached without it) */
    public function model(): Model;

    /**
     * @param list<int> $ids
     * @return array<int,array{id:int,name:string,level:int}> keyed by id; ids that do not exist are absent
     */
    public function byIds(array $ids): array;

    /** @return array<int,int> tier id => level */
    public function idsByLevel(): array;

    /** the tier model with this id, or null (no such tier, or no VIP feature): what the grant of a level to a user is handed */
    public function findModel(int $id): ?Model;

    /** the class name a reward row stores in `rewardable_type` for a tier ('' without the VIP feature: nothing to point at) */
    public function modelClass(): string;

    /**
     * The tier a reward row points at through its `$column` (a drop-in for `hasOne(OVip::class, 'id', 'target')`): `$row->vip` is the
     * tier model, or null. Without the VIP feature it finds nothing.
     */
    public function relation(Model $owner, string $column = 'target'): HasOne;

    /**
     * The tier as the model the VIP grants read (id, expire, level, ...), or null when there is no such tier (or no VIP feature). For a
     * payer that must tell "this tier has no duration to give" from "the write failed" before it asks the granter (PrizeGrants).
     */
    public function tier(int $id): ?object;
}
