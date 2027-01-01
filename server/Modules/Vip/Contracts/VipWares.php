<?php

declare(strict_types=1);

namespace Modules\Vip\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * PORT VipWares: the store items a VIP level carries (a product with a `level`). The product class is the store's
 * ({@see modelClass()}: the registered `ware` model, or an empty stand-in when no store is on, so a relation over it is safe and
 * answers nothing); what the store decides (which product a level shows, the picture list, the unlinked items) is asked through the
 * `vip_wares.*` feature calls and answers "nothing" when nobody answers.
 */
interface VipWares
{
    /** is a store answering (installed and switched on): the screens that edit products hide themselves when not */
    public function available(): bool;

    /** @return class-string<Model> */
    public function modelClass(): string;

    public function find(int|string|null $id): ?Model;

    public function findOrFail(int|string|null $id): Model;

    public function valueOf(int|string|null $id, string $column): mixed;

    public function create(array $attributes): Model;

    /** the level's own and linked products of one type that are active for the VIP */
    public function levelItems(int $level, int|string|null $type): Builder;

    public function ownItemExists(mixed $level, mixed $type, mixed $exceptId = null): bool;

    public function vipItem(int $level, int|string|null $type, array $getTypes = [1]): ?Model;

    public function vipImages(array $types, array $levels): array;

    public function vipGift(mixed $level, mixed $type): ?Model;

    public function itemsOf(iterable $levels, iterable $types): Collection;

    public function itemCount(mixed $level): int;

    public function unlinkedStoreItem(mixed $id, int|string|null $type): ?Model;

    public function unlinkedStoreItems(int|string|null $type): Collection;

    public function deactivateItems(mixed $level): int;

    /** the name of a privilege / product type in the panel's language, or $fallback (or the type) when the store does not name it */
    public function typeLabel(int|string|null $type, ?string $fallback = null): string;

    /** @return array<int,string> type => name for the given types (none when the store names none) */
    public function typeOptions(array $only): array;

    /** the colour of the product of this type the user wears (the app reads it as text), or an empty string when he wears none */
    public function hasColorInPack(int|string $userId, int $type, bool $useStatus): string;

    /** a product as the app's list shows it (plain array), or null */
    public function resource(object $ware): ?array;
}
