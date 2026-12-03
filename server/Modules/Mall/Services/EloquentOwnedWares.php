<?php

declare(strict_types=1);

namespace Modules\Mall\Services;

use App\Support\DayCount;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Contracts\OwnedWares;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;

/** The real OwnedWares: what a user holds, read from the packs; the rules of a duration are WearService's and PackDuration's (#420). */
final class EloquentOwnedWares implements OwnedWares
{
    /** the pack / product get_type of an item the user put there himself */
    private const UPLOAD = 5;

    /** the pack get_types that are prizes: activity, treasure box */
    private const REWARD_GET_TYPES = [2, 3];

    public function heldBy(int $userId, int $type): array
    {
        return array_column($this->held([$userId], $type), 'item');
    }

    public function heldByMany(array $userIds, int $type): array
    {
        $byUser = [];
        foreach ($this->held($userIds, $type) as $row) {
            $byUser[$row['user_id']][] = $row['item'];
        }

        return $byUser;
    }

    /**
     * The held packs of these users of this type, newest first, with their product, in one query.
     *
     * @param  array<int, mixed>  $userIds
     * @return list<array{user_id:int, item:array<string, mixed>}>
     */
    private function held(array $userIds, int $type): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        return Pack::query()->leftJoin('wares', 'wares.id', '=', 'packs.target_id')
            ->select('packs.*', 'wares.name as ware_name', 'wares.show_img as ware_show_img', 'wares.img2 as ware_img2', 'wares.get_type as ware_get_type')
            ->whereIn('packs.user_id', $ids)->where('packs.type', $type)->stillHeld()
            ->orderByDesc('packs.id')->get()
            ->map(fn (Pack $pack): array => [
                'user_id' => (int) $pack->user_id,
                'item' => [
                    'pack_id' => (int) $pack->id,
                    'ware_id' => (int) $pack->target_id,
                    'name' => $pack->ware_name,
                    'image' => $pack->ware_show_img,
                    'images' => ['show_img' => $pack->ware_show_img, 'img2' => $pack->ware_img2],
                    'expires_at' => $pack->expire === null ? null : (int) $pack->expire,
                    'days' => (int) $pack->days,
                    'source' => $this->source($pack, $pack->ware_get_type),
                ],
            ])->all();
    }

    public function imagesOfHeld(array $ownerByPack, int $type): array
    {
        $pairs = [];
        foreach ($ownerByPack as $packId => $userId) {
            if ((int) $packId > 0 && (int) $userId > 0) {
                $pairs[(int) $packId] = (int) $userId;
            }
        }

        if ($pairs === []) {
            return [];
        }

        return Pack::query()->join('wares', 'wares.id', '=', 'packs.target_id')
            ->where('packs.type', $type)->stillHeld()
            ->where(function ($owned) use ($pairs) {
                foreach ($pairs as $packId => $userId) {
                    $owned->orWhere(fn ($one) => $one->where('packs.id', $packId)->where('packs.user_id', $userId));
                }
            })
            ->pluck('wares.show_img', 'packs.id')->all();
    }

    public function start(int $userId, int $packId): ?array
    {
        return $this->inTransaction(function () use ($userId, $packId): ?array {
            $pack = Pack::query()->lockForUpdate()->find($packId);

            if ($pack === null || (int) $pack->user_id !== $userId || ! in_array((int) $pack->type, StoreTypes::knownTypes(), true)) {
                return null;
            }

            $ware = Ware::query()->find($pack->target_id);

            if ($ware === null || $this->ended($pack)) {
                return null;
            }

            if ($pack->expire === null) {
                // the first use (WearService::firstWearExpire): a pack with no duration is refused, never started as "for good"
                if ((int) $pack->days < 1) {
                    return null;
                }

                $pack->expire = (int) min(now()->addDays(min((int) $pack->days, DayCount::maxDays()))->timestamp, DayCount::horizon());
                $pack->save();
            }

            return ['pack_id' => (int) $pack->id, 'ware_id' => (int) $ware->id, 'image' => $ware->show_img, 'images' => ['show_img' => $ware->show_img, 'img2' => $ware->img2], 'expires_at' => (int) $pack->expire];
        });
    }

    public function grantOwn(int $userId, int $type, string $image, string $name, int $days): int
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('grantOwn writes a product and a pack: the caller opens the transaction (with its payment) first.');
        }

        if (! DayCount::isValidDays($days) || trim($image) === '' || trim($name) === '' || strlen($image) > 255 || strlen($name) > 255 || ! $this->isPlainPath($image)) {
            throw new \InvalidArgumentException('An owned item needs an image, a name and a duration of at least 1 day.');
        }

        if (! in_array($type, StoreTypes::knownTypes(), true) || ! DB::table('users')->where('id', $userId)->whereNull('deleted_at')->exists()) {
            throw new \InvalidArgumentException('An owned item needs a user and a type the store knows.');
        }

        // not a store product: nobody can buy it (the store sells get_type 4 and 6 only), it is the user's alone
        $ware = Ware::query()->create([
            'type' => $type, 'get_type' => self::UPLOAD, 'enable' => 2, 'price' => 0, 'show_img' => $image, 'name' => $name, 'expire' => $days,
        ]);

        return (int) Pack::query()->create([
            'user_id' => $userId, 'type' => $type, 'target_id' => $ware->id, 'get_type' => self::UPLOAD, 'num' => 1, 'days' => $days,
            'expire' => (int) min(now()->getTimestamp() + $days * 86400, DayCount::horizon()),
            'is_read' => 1, 'receive_type' => 'owned-upload',
        ])->id;
    }

    public function revoke(int $packId): bool
    {
        return $this->inTransaction(function () use ($packId): bool {
            $pack = Pack::query()->lockForUpdate()->find($packId);

            // only what a user put there himself: a bought, gifted or VIP pack is not taken away through this port
            if ($pack === null || (int) $pack->get_type !== self::UPLOAD || $this->ended($pack)) {
                return false;
            }

            $pack->expire = time() - 1;
            $pack->save();

            return true;
        });
    }

    /** a relative file path as the storage gives it back: letters, digits, `_ - . /` and spaces, no `..`, no leading slash (no scheme, backslash, markup or control character) */
    private function isPlainPath(string $image): bool
    {
        return preg_match('~\A[\p{L}\p{N}_\-][\p{L}\p{N}_\-. /]*\z~u', $image) === 1 && ! str_contains($image, '..');
    }

    /** a started pack whose end has passed (0 = for good, null = not started: neither has ended) */
    private function ended(Pack $pack): bool
    {
        return $pack->expire !== null && (int) $pack->expire !== 0 && (int) $pack->expire < time();
    }

    private function source(Pack $pack, mixed $wareGetType): string
    {
        if ((int) $wareGetType === self::UPLOAD || (int) $pack->get_type === self::UPLOAD) {
            return self::SOURCE_UPLOAD;
        }

        if ($pack->sender_id !== null) {
            return self::SOURCE_GIFT;
        }

        return in_array((int) $pack->get_type, self::REWARD_GET_TYPES, true) ? self::SOURCE_REWARD : self::SOURCE_SHOP;
    }

    /** the caller's transaction when it has one, else our own: the row lock holds only inside one */
    private function inTransaction(callable $work): mixed
    {
        return DB::transactionLevel() > 0 ? $work() : DB::transaction($work);
    }
}
