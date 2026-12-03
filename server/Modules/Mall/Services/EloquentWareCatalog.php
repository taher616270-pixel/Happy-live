<?php

declare(strict_types=1);

namespace Modules\Mall\Services;

use Modules\Mall\Contracts\WareCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Mall\Admin\Selectables\Wares;
use Modules\Mall\Admin\Selectables\WaresByType;
use Modules\Mall\Models\Ware;
use Modules\Mall\Repositories\WareRepository;

/** The real catalogue: the bag's wares table, behind the typed questions the other features ask. */
final class EloquentWareCatalog implements WareCatalog
{
    /** a VIP level points at its own item (get_type 1) or at a store item (4 bought / 6 won) instead of a copy (owner decision, #329) */
    private const VIP_GET_TYPES = [1, 4, 6];

    public function __construct(private readonly WareRepository $repository)
    {
    }

    public function model(): Model
    {
        return new Ware();
    }

    public function modelClass(): string
    {
        return Ware::class;
    }

    public function picker(string $kind): string
    {
        return $kind === self::PICK_BY_TYPE ? WaresByType::name() : Wares::name();
    }

    public function belongsTo(Model $child, string $foreignKey, ?string $ownerKey = null): BelongsTo
    {
        return $child->belongsTo(Ware::class, $foreignKey, $ownerKey);
    }

    public function hasOne(Model $parent, string $foreignKey, string $localKey): HasOne
    {
        return $parent->hasOne(Ware::class, $foreignKey, $localKey);
    }

    public function hasMany(Model $parent, string $foreignKey, string $localKey): HasMany
    {
        return $parent->hasMany(Ware::class, $foreignKey, $localKey);
    }

    public function onSale(int $type): Builder
    {
        return Ware::query()->where('enable', 1)->whereIn('get_type', [4, 6])->where('type', $type);
    }

    public function forSale(int $id): ?Model
    {
        return Ware::query()->where('enable', 1)->whereIn('get_type', [4, 6])->whereKey($id)->first();
    }

    public function ofType(int $type): Builder
    {
        return Ware::query()->where('type', $type);
    }

    public function createdOnSaleSince(mixed $since): int
    {
        return Ware::query()->where('created_at', '>', $since)->where('enable', 1)->whereIn('get_type', [4, 6])->count();
    }

    public function find(int|string|null $id): ?Model
    {
        return $id === null ? null : Ware::query()->find($id);
    }

    public function findOrFail(int|string|null $id): Model
    {
        return Ware::query()->findOrFail($id);
    }

    public function findMany(iterable $ids): Collection
    {
        return Ware::query()->whereIn('id', $this->ints($ids))->get();
    }

    public function exists(int|string|null $id): bool
    {
        return $id !== null && Ware::query()->whereKey($id)->exists();
    }

    public function existsWithValue(int $type, string $value): bool
    {
        return Ware::query()->where('type', $type)->where('value', $value)->exists();
    }

    public function valueOf(int|string|null $id, string $column): mixed
    {
        return $id === null ? null : Ware::query()->whereKey($id)->value($column);
    }

    public function listOfType(int|string|null $type, array $columns = ['*']): Collection
    {
        return Ware::query()->where('type', $type)->get($columns);
    }

    public function listOfTypes(array $types, array $columns = ['*']): Collection
    {
        return Ware::query()->select($columns)->whereIn('type', $types)->get();
    }

    public function findOfType(int|string|null $id, int $type, bool $enabledOnly = false): ?Model
    {
        return Ware::query()->where('id', $id)->where('type', $type)->when($enabledOnly, fn ($q) => $q->where('enable', 1))->first();
    }

    public function findManyOfType(iterable $ids, int $type): Collection
    {
        return Ware::query()->whereIn('id', $this->ints($ids))->where('type', $type)->get();
    }

    public function total(): int
    {
        return Ware::query()->count();
    }

    public function create(array $attributes): Model
    {
        return Ware::create($attributes);
    }

    public function cpCard(int $seats): ?Model
    {
        return Ware::select('id', 'price', 'num')->where('type', 100)->where('get_type', 100)->where('num', $seats)->first();
    }

    public function countsByCategory(int $type, bool $onlyFree): array
    {
        $query = $onlyFree ? Ware::query()->isNotUsedInPacks() : Ware::query();

        return $query->where('type', $type)->whereNotNull('category_id')
            ->groupBy('category_id')->selectRaw('category_id, COUNT(*) as n')->pluck('n', 'category_id')
            ->map(fn ($n) => (int) $n)->all();
    }

    public function vipItem(int $level, int|string|null $type, array $getTypes = [1]): ?Model
    {
        return Ware::query()->whereIn('get_type', $getTypes)->where('level', $level)->where('type', $type)->first();
    }

    public function vipActiveItems(int $level, array $types): Collection
    {
        return Ware::query()->whereIn('get_type', self::VIP_GET_TYPES)
            ->where('enable', 1)
            ->where('level', $level)
            ->whereIn('type', $types)
            ->where('is_active_for_vip', 1)
            ->get();
    }

    public function vipLevelItems(int $level, int|string|null $type): Builder
    {
        return Ware::query()
            ->where('level', $level)
            ->whereIn('get_type', self::VIP_GET_TYPES)
            ->where('type', $type)
            ->where('is_active_for_vip', 1);
    }

    public function vipOwnItemExists(mixed $level, mixed $type, mixed $exceptId = null): bool
    {
        return Ware::query()->where('level', $level)->where('type', $type)->where('get_type', 1)
            ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))
            ->exists();
    }

    public function unlinkedStoreItem(mixed $id, int|string|null $type): ?Model
    {
        return Ware::query()->whereIn('get_type', [4, 6])->where('type', $type)->whereNull('level')->find($id);
    }

    public function unlinkedStoreItems(int|string|null $type): Collection
    {
        return Ware::query()->whereIn('get_type', [4, 6])->where('type', $type)->whereNull('level')->select('id', 'name', 'title')->get();
    }

    public function deactivateVipItems(mixed $level): int
    {
        return Ware::query()->where('level', $level)->update(['is_active_for_vip' => false]);
    }

    public function vipTypeSummary(array $types): Collection
    {
        return Ware::query()
            ->selectRaw('type, MIN(level) as min_level, MAX(level) as max_level, MIN(id) as min_id, MAX(id) as max_id')
            ->whereIn('type', $types)
            ->where('is_active_for_vip', true)
            ->groupBy('type')
            ->get();
    }

    public function vipImages(array $types, array $levels): array
    {
        return $this->repository->getWithTypesAndLevels($types, $levels);
    }

    public function vipGift(mixed $level, mixed $type): ?Model
    {
        return $this->repository->giftOVip($level, $type);
    }

    public function vipItemsOf(iterable $levels, iterable $types): Collection
    {
        return $this->repository->getOVip($levels, $types);
    }

    public function vipItemCount(mixed $level): int
    {
        return (int) $this->repository->countWareByLevel($level);
    }

    public function vipItemsOfType(mixed $type, mixed $level): Collection
    {
        return $this->repository->getByTypeAndLevel($type, $level);
    }

    /** @return list<int> */
    private function ints(iterable $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[] = (int) $id;
        }

        return $out;
    }
}
