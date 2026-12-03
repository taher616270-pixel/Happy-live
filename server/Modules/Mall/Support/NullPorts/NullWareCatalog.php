<?php

declare(strict_types=1);

namespace Modules\Mall\Support\NullPorts;

use Modules\Mall\Contracts\WareCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Mall\Support\NullPorts\NullWare;
use Modules\Mall\Support\NullPorts\NullWaresByTypePicker;
use Modules\Mall\Support\NullPorts\NullWaresPicker;

/** Without the bag there is no catalogue and no wares table: nothing exists, nothing is on sale, and no query is ever sent. */
final class NullWareCatalog implements WareCatalog
{
    public function model(): Model
    {
        return new NullWare();
    }

    public function modelClass(): string
    {
        return NullWare::class;
    }

    public function picker(string $kind): string
    {
        return $kind === self::PICK_BY_TYPE ? NullWaresByTypePicker::name() : NullWaresPicker::name();
    }

    public function belongsTo(Model $child, string $foreignKey, ?string $ownerKey = null): BelongsTo
    {
        return $child->belongsTo(NullWare::class, $foreignKey, $ownerKey);
    }

    public function hasOne(Model $parent, string $foreignKey, string $localKey): HasOne
    {
        return $parent->hasOne(NullWare::class, $foreignKey, $localKey);
    }

    public function hasMany(Model $parent, string $foreignKey, string $localKey): HasMany
    {
        return $parent->hasMany(NullWare::class, $foreignKey, $localKey);
    }

    public function onSale(int $type): Builder
    {
        return NullWare::query();
    }

    public function forSale(int $id): ?Model
    {
        return null;
    }

    public function ofType(int $type): Builder
    {
        return NullWare::query();
    }

    public function createdOnSaleSince(mixed $since): int
    {
        return 0;
    }

    public function find(int|string|null $id): ?Model
    {
        return null;
    }

    public function findOrFail(int|string|null $id): Model
    {
        throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(NullWare::class, [$id]);
    }

    public function findMany(iterable $ids): Collection
    {
        return new Collection();
    }

    public function exists(int|string|null $id): bool
    {
        return false;
    }

    public function existsWithValue(int $type, string $value): bool
    {
        return false;
    }

    public function valueOf(int|string|null $id, string $column): mixed
    {
        return null;
    }

    public function listOfType(int|string|null $type, array $columns = ['*']): Collection
    {
        return new Collection();
    }

    public function listOfTypes(array $types, array $columns = ['*']): Collection
    {
        return new Collection();
    }

    public function findOfType(int|string|null $id, int $type, bool $enabledOnly = false): ?Model
    {
        return null;
    }

    public function findManyOfType(iterable $ids, int $type): Collection
    {
        return new Collection();
    }

    public function total(): int
    {
        return 0;
    }

    public function create(array $attributes): Model
    {
        throw new \LogicException('There is no catalogue on this server: a product cannot be created.');
    }

    public function cpCard(int $seats): ?Model
    {
        return null;
    }

    public function countsByCategory(int $type, bool $onlyFree): array
    {
        return [];
    }

    public function vipItem(int $level, int|string|null $type, array $getTypes = [1]): ?Model
    {
        return null;
    }

    public function vipActiveItems(int $level, array $types): Collection
    {
        return new Collection();
    }

    public function vipLevelItems(int $level, int|string|null $type): Builder
    {
        return NullWare::query();
    }

    public function vipOwnItemExists(mixed $level, mixed $type, mixed $exceptId = null): bool
    {
        return false;
    }

    public function unlinkedStoreItem(mixed $id, int|string|null $type): ?Model
    {
        return null;
    }

    public function unlinkedStoreItems(int|string|null $type): Collection
    {
        return new Collection();
    }

    public function deactivateVipItems(mixed $level): int
    {
        return 0;
    }

    public function vipTypeSummary(array $types): Collection
    {
        return new Collection();
    }

    public function vipImages(array $types, array $levels): array
    {
        return [];
    }

    public function vipGift(mixed $level, mixed $type): ?Model
    {
        return null;
    }

    public function vipItemsOf(iterable $levels, iterable $types): Collection
    {
        return new Collection();
    }

    public function vipItemCount(mixed $level): int
    {
        return 0;
    }

    public function vipItemsOfType(mixed $type, mixed $level): Collection
    {
        return new Collection();
    }
}
