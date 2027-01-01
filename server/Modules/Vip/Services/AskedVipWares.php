<?php

declare(strict_types=1);

namespace Modules\Vip\Services;

use App\Support\FeatureCalls;
use App\Support\FeatureModels;
use App\Support\FeatureSwitch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Vip\Contracts\VipWares;
use Modules\Vip\Support\NullPorts\NoWare;

/** The VipWares port: the product class from the `ware` model key, the store's own rules from the `vip_wares.*` feature calls. */
final class AskedVipWares implements VipWares
{
    private const VIP_GET_TYPES = [1, 4, 6];

    public function available(): bool
    {
        return FeatureModels::has('ware') && FeatureSwitch::ownerOn('mall');
    }

    public function modelClass(): string
    {
        return $this->available() ? FeatureModels::of('ware') : NoWare::class;
    }

    public function find(int|string|null $id): ?Model
    {
        return $id === null ? null : $this->modelClass()::query()->find($id);
    }

    public function findOrFail(int|string|null $id): Model
    {
        return $this->modelClass()::query()->findOrFail($id);
    }

    public function valueOf(int|string|null $id, string $column): mixed
    {
        return $id === null ? null : $this->modelClass()::query()->whereKey($id)->value($column);
    }

    public function create(array $attributes): Model
    {
        if (! $this->available()) {
            throw new \LogicException('There is no store on this server: a product cannot be created.');
        }

        return $this->modelClass()::create($attributes);
    }

    public function levelItems(int $level, int|string|null $type): Builder
    {
        return $this->modelClass()::query()
            ->where('level', $level)
            ->whereIn('get_type', self::VIP_GET_TYPES)
            ->where('type', $type)
            ->where('is_active_for_vip', 1);
    }

    public function ownItemExists(mixed $level, mixed $type, mixed $exceptId = null): bool
    {
        return $this->modelClass()::query()->where('level', $level)->where('type', $type)->where('get_type', 1)
            ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))
            ->exists();
    }

    public function vipItem(int $level, int|string|null $type, array $getTypes = [1]): ?Model
    {
        return FeatureCalls::call('vip_wares.vip_item', null, $level, $type, $getTypes);
    }

    public function vipImages(array $types, array $levels): array
    {
        return (array) FeatureCalls::call('vip_wares.vip_images', [], $types, $levels);
    }

    public function vipGift(mixed $level, mixed $type): ?Model
    {
        return FeatureCalls::call('vip_wares.vip_gift', null, $level, $type);
    }

    public function itemsOf(iterable $levels, iterable $types): Collection
    {
        return FeatureCalls::call('vip_wares.vip_items_of', new Collection(), $levels, $types);
    }

    public function itemCount(mixed $level): int
    {
        return (int) FeatureCalls::call('vip_wares.vip_item_count', 0, $level);
    }

    public function unlinkedStoreItem(mixed $id, int|string|null $type): ?Model
    {
        return FeatureCalls::call('vip_wares.unlinked_store_item', null, $id, $type);
    }

    public function unlinkedStoreItems(int|string|null $type): Collection
    {
        return FeatureCalls::call('vip_wares.unlinked_store_items', new Collection(), $type);
    }

    public function deactivateItems(mixed $level): int
    {
        return (int) FeatureCalls::call('vip_wares.deactivate_vip_items', 0, $level);
    }

    public function typeLabel(int|string|null $type, ?string $fallback = null): string
    {
        $label = (string) FeatureCalls::call('vip_wares.type_label', (string) ($fallback ?? $type), $type, $fallback);

        // a name nobody translated comes back as its own key ("ware_type_21": the translation of a feature that is off): never shown, the stored name is
        return preg_match('/^ware_type_\w+$/', $label) === 1 ? (string) ($fallback ?? '') : $label;
    }

    public function typeOptions(array $only): array
    {
        return (array) FeatureCalls::call('vip_wares.type_options', [], $only);
    }

    public function hasColorInPack(int|string $userId, int $type, bool $useStatus): string
    {
        $color = FeatureCalls::call('vip_wares.has_color_in_pack', '', $userId, $type, $useStatus);

        return is_string($color) ? $color : '';
    }

    public function resource(object $ware): ?array
    {
        return FeatureCalls::call('vip_wares.resource', null, $ware);
    }
}
