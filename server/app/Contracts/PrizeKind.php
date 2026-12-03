<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One kind of prize a reward screen can hand out (the catalogue it picks from and the grant it pays with), served by the feature that
 * owns the items. The feature registers its kind in {@see \App\Support\Rewards\PrizeKinds}; a reward feature asks for the kind by the
 * name its own rows store and never names the owner. A kind nobody registered answers "no such item" and grants nothing.
 *
 * `$item` is the owner's own model (the base never types it). A grant may be sensitive: the owner's implementation owns its transaction.
 */
interface PrizeKind
{
    /** is a feature serving this kind on this server (a server with it and no item yet is still "installed") */
    public function installed(): bool;

    /** @return list<array{id:int,name:string,level:int}> */
    public function all(): array;

    /** @return array{id:int,name:string,level:int}|null */
    public function find(int $id): ?array;

    /** a fresh item model, for a grid or a form built on the items; the unserved kind throws (no screen can be reached without the owner) */
    public function model(): Model;

    /**
     * @param list<int> $ids
     * @return array<int,array{id:int,name:string,level:int}> keyed by id; ids that do not exist are absent
     */
    public function byIds(array $ids): array;

    /** @return array<int,int> item id => level */
    public function idsByLevel(): array;

    /** the item model with this id, or null (no such item, or the kind is not served) */
    public function findModel(int $id): ?Model;

    /** the class name a reward row stores in `rewardable_type` for this kind ('' when not served) */
    public function modelClass(): string;

    /** the item a reward row points at through its `$column` (a drop-in for `hasOne(Item::class, 'id', 'target')`): `$row->item` is the model, or null */
    public function relation(Model $owner, string $column = 'target'): HasOne;

    /** the item as the model the grants read, or null */
    public function tier(int $id): ?object;

    /** the Selectable class a reward form opens to pick an item ('' when the kind is not served) */
    public function picker(): string;

    /** gives the item. false = not granted (no usable duration, the write failed and was rolled back, or the kind is not served) */
    public function grant(User $user, object $item, $expire, $sender = null, $receiveType = '', $isUsed = null, $sendNotification = 1, $message = null, $img = null): bool;

    /** takes back the item `$id` that `$receiveType` gave */
    public function revoke(User $user, $id, $receiveType);
}
