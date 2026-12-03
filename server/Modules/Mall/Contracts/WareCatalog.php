<?php

declare(strict_types=1);

namespace Modules\Mall\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * PORT (features -> bag): the catalogue of items ("wares": frames, bubbles, entrances, VIP items...). The catalogue is the
 * bag's; every other feature (the store, the VIP, the events and every reward screen) reads it HERE, with typed questions, and never
 * names the bag's model, its repository or its pickers. The bag binds the real one from its provider; a base without it gets
 * NullWareCatalog: nothing exists, nothing is on sale, and no query is sent (there is no wares table on such a server).
 *
 * The rows are plain Eloquent models. Where a screen needs a model to scaffold itself (a grid, a form) it asks for model(); where an
 * entity points at a product it asks for the relation (belongsTo / hasOne / hasMany), so `with('ware')` and `$row->ware` keep working
 * and answer null without the bag.
 */
#[\Illuminate\Container\Attributes\Bind(\Modules\Mall\Support\NullPorts\NullWareCatalog::class)]
interface WareCatalog
{
    /** the value stored in `rewardable_type` of the rows that point at a product (role rewards, milestones): a stored name, frozen */
    public const REWARDABLE_TYPE = 'App\Models\Ware';

    /** every product a reward screen may pick (all kinds but the VIP's own) */
    public const PICK_ALL = 'all';

    /** the picker of a reward screen that first chooses the kind of the product */
    public const PICK_BY_TYPE = 'by_type';

    // ---------------------------------------------------------------- what a screen needs to scaffold itself

    /** a blank product, to hand to a panel Grid / Form / Show (the bag's own Ware, or an empty stand-in without the bag) */
    public function model(): Model;

    /** the class of the product model: the key of the panel registries and of the model-keyed guards */
    public function modelClass(): string;

    /** the Selectable class a reward form opens to pick a product (PICK_ALL | PICK_BY_TYPE); empty without the bag */
    public function picker(string $kind): string;

    /** `belongsTo` the product through `$foreignKey` of the entity (a drop-in for `belongsTo(Ware::class, ...)`) */
    public function belongsTo(Model $child, string $foreignKey, ?string $ownerKey = null): BelongsTo;

    /** `hasOne` product whose `$foreignKey` equals the entity's `$localKey` (a drop-in for `hasOne(Ware::class, ...)`) */
    public function hasOne(Model $parent, string $foreignKey, string $localKey): HasOne;

    /** `hasMany` products whose `$foreignKey` equals the entity's `$localKey` */
    public function hasMany(Model $parent, string $foreignKey, string $localKey): HasMany;

    // ---------------------------------------------------------------- the store: what is on sale

    /** the products of one kind the store offers: enabled, and bought (get_type 4) or won (get_type 6) */
    public function onSale(int $type): Builder;

    /** one item by id, on sale or not (a prize or a gift is not bought); null when it does not exist or there is no bag */
    public function find(int $id): ?object;

    /** one product, only when it is on sale */
    public function forSale(int $id): ?Model;

    /** every product of one kind, on sale or not (the bubble and wabble screens, the panel's pickers) */
    public function ofType(int $type): Builder;

    /** how many products on sale were added after `$since` (the store's unread counter) */
    public function createdOnSaleSince(mixed $since): int;

    // ---------------------------------------------------------------- lookups

    public function findOrFail(int|string|null $id): Model;

    /** the products with these ids (any order) */
    public function findMany(iterable $ids): Collection;

    public function exists(int|string|null $id): bool;

    /** is there a product of this kind carrying this `value` */
    public function existsWithValue(int $type, string $value): bool;

    /** one column of one product (null when there is none) */
    public function valueOf(int|string|null $id, string $column): mixed;

    /** every product of one kind (optionally only these columns) */
    public function listOfType(int|string|null $type, array $columns = ['*']): Collection;

    /** every product of these kinds */
    public function listOfTypes(array $types, array $columns = ['*']): Collection;

    /** one product, only when it is of this kind (and, when asked, enabled) */
    public function findOfType(int|string|null $id, int $type, bool $enabledOnly = false): ?Model;

    /** the products with these ids that are of this kind */
    public function findManyOfType(iterable $ids, int $type): Collection;

    /** how many products there are, of every kind (the panel's home counter) */
    public function total(): int;

    /** a new product row; the bag's own hooks run */
    public function create(array $attributes): Model;

    /** the product of the CP couple-slots card with this many couple slots (the couple profile's default card) */
    public function cpCard(int $seats): ?Model;

    /** @return array<int,int> category_id => how many products of this kind it holds (only the ones nobody holds when $onlyFree) */
    public function countsByCategory(int $type, bool $onlyFree): array;

    // ---------------------------------------------------------------- the VIP levels' items (a product with a `level`)

    /** the first product of a VIP level of one kind among these get_types (1 = the level's own, 4/6 = a store item it points to) */
    public function vipItem(int $level, int|string|null $type, array $getTypes = [1]): ?Model;

    /** the enabled, VIP-active items of a level of these kinds (get_type 1/4/6) */
    public function vipActiveItems(int $level, array $types): Collection;

    /** the item rows of one VIP level and kind as the panel's grid reads them (get_type 1/4/6, active for the VIP) */
    public function vipLevelItems(int $level, int|string|null $type): Builder;

    /** does this level already have its own (get_type 1) item of this kind, other than `$exceptId` */
    public function vipOwnItemExists(mixed $level, mixed $type, mixed $exceptId = null): bool;

    /** a store item (get_type 4/6) of this kind not linked to any VIP level yet */
    public function unlinkedStoreItem(mixed $id, int|string|null $type): ?Model;

    /** @return Collection the store items (id, name, title) of this kind not linked to any VIP level yet */
    public function unlinkedStoreItems(int|string|null $type): Collection;

    /** switch every item of a VIP level off for the VIP (the form re-activates the chosen ones) */
    public function deactivateVipItems(mixed $level): int;

    /** per kind: the lowest and highest level and id of the items active for the VIP (the privilege list's summary) */
    public function vipTypeSummary(array $types): Collection;

    /** the frame (4) / intro (6) items of VIP levels: type => level => item (id, img2, type, level) */
    public function vipImages(array $types, array $levels): array;

    /** the item a level gifts for a kind (active for the VIP) */
    public function vipGift(mixed $level, mixed $type): ?Model;

    /** the items (get_type 1/4/6) of these levels and kinds */
    public function vipItemsOf(iterable $levels, iterable $types): Collection;

    /** how many enabled, VIP-active items a level has */
    public function vipItemCount(mixed $level): int;

    /** the items (get_type 1/4/6) of one kind of one level */
    public function vipItemsOfType(mixed $type, mixed $level): Collection;
}
