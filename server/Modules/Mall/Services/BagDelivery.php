<?php

namespace Modules\Mall\Services;

use App\Exceptions\InvalidDurationException;
use Modules\Mall\Exceptions\PackChangedDuringPurchaseException;
use Modules\Mall\Models\Pack;
use Modules\Mall\Services\Wear\WearService;
use Illuminate\Support\Facades\DB;

/**
 * The delivery of a purchase to the bag: the pack rows of a purchase, moved here unchanged from the store's MallService (owner decision 2026-10-16: the store
 * sells and hands over, the bag writes). The store charges the payer first (users first, packs second, the order every money transaction
 * takes) and calls deliver() inside the same transaction; a refusal thrown here rolls the coins back with it.
 *
 * What a purchase does to the bag (the rules MallService had, in the same order):
 *  - nothing held: a new pack;
 *  - held and running: its end moves later by the units bought;
 *  - held and unopened: the units are added to its days (its clock still starts at the first use);
 *  - held for good: refused; one that would pass the ceiling: refused;
 *  - held and expired: replaced by a new pack.
 * The decision is read once without a lock, and then verified under the lock inside the transaction: a pack that changed in between
 * (#646) is either the pack of a purchase that committed first (the units are then added to it) or a refusal (PackChangedDuringPurchase).
 */
final class BagDelivery
{
    public function transaction(object $ware, \Closure $work)
    {
        return DB::transaction($work, attempts: 3);
    }

    public function holdsForGood(int $ownerId, object $ware): bool
    {
        $held = $this->held($ownerId, (int) $ware->id);

        return $held !== null && $held->expire !== null && (int) $held->expire === 0;
    }

    public function accepts(int $ownerId, object $ware, int $quantity): bool
    {
        $held = $this->held($ownerId, (int) $ware->id);
        if ($held === null) {
            return true;
        }

        return match ($this->kind($held)) {
            'permanent' => false,
            'running' => (int) $ware->expire !== 0
                && (int) $held->expire + ($quantity * (int) $ware->expire * 86400) <= \App\Support\DayCount::horizon(),
            'unstarted' => (int) $ware->expire !== 0
                && (int) $held->days + \Modules\Mall\Support\PackDuration::wareDaysFor($ware, $quantity) <= \Modules\Mall\Support\PackDuration::purchaseMaxDays(),
            default => true, // expired: replaced
        };
    }

    public function deliver(int $ownerId, object $ware, int $quantity, int|float|string $totalPrice, string $receiveType, ?int $senderId): int
    {
        $held = $this->held($ownerId, (int) $ware->id);
        $stale = null;

        if ($held !== null) {
            if ($this->kind($held) === 'expired') {
                $stale = $held;
            } else {
                return $this->extend($held, $ware, $quantity, $totalPrice);
            }
        }

        return $this->create($ownerId, $ware, $quantity, $totalPrice, $receiveType, $senderId, $stale);
    }

    /** a VIP's own row is never "the pack the user holds" */
    private function held(int $ownerId, int $wareId): ?Pack
    {
        return Pack::query()->where('user_id', $ownerId)->where('target_id', $wareId)->whereNull('vip_user_id')->first();
    }

    private function create(int $ownerId, object $ware, int $quantity, int|float|string $totalPrice, string $receiveType, ?int $senderId, ?Pack $stale): int
    {
        if ($stale !== null) {
            $this->lockedPack((int) $stale->id, 'expired')->delete();
        }

        // #425: users before packs, the order every other writer of this pair takes - with no pack yet, a gift's receiver row is the lock
        // two gifts of the same ware to the same receiver take turns on.
        if ($senderId !== null && $stale === null) {
            DB::table('users')->where('id', $ownerId)->lockForUpdate()->value('id');
        }

        if ($stale === null) {
            // #646: whether the owner holds this ware is decided HERE, on the committed state, after his row is locked, not on the read made
            // before this transaction: a LOCKING read, a current read, so it sees what a parallel purchase committed.
            $existing = Pack::query()->where('user_id', $ownerId)->where('target_id', $ware->id)->whereNull('vip_user_id')->lockForUpdate()->first();
            if ($existing !== null) {
                if ($this->kind($existing) === 'expired') {
                    $this->lockedPack((int) $existing->id, 'expired')->delete();
                } else {
                    // a parallel purchase of this ware committed first: this one is placed as the extension it is
                    return $this->extend($existing, $ware, $quantity, $totalPrice);
                }
            }
        }

        $data = [
            'user_id' => $ownerId,
            'type' => $ware->type,
            'get_type' => $ware->get_type,
            'target_id' => $ware->id,
            // #292: the item count delivered must match what was charged (price x quantity)
            'num' => $quantity,
            'is_read' => 1,
            'use_num' => WearService::initialUseNum((int) $ware->type, $ware->num),
            'price' => $totalPrice,
            'receive_type' => $receiveType,
            'days' => \Modules\Mall\Support\PackDuration::wareDaysFor($ware, $quantity),
        ];
        if ($senderId === null) {
            $data['price_item'] = $ware->price;
        } else {
            $data['expire'] = null;
            $data['sender_id'] = $senderId;
        }

        return (int) Pack::query()->create($data)->id;
    }

    /** the held pack gets more of the same item: a later end (running) or more days (unopened); a permanent one, or past the ceiling: refused */
    private function extend(Pack $held, object $ware, int $quantity, int|float|string $totalPrice): int
    {
        $kind = $this->kind($held);

        // If pack is permanent (expire = 0)
        if ($kind === 'permanent') {
            throw new InvalidDurationException('permanent');
        }

        if ($kind === 'running') {
            if ((int) $ware->expire === 0) {
                throw new InvalidDurationException('permanent ware');
            }
            // #420: a quantity can stretch a running pack into "forever in disguise"
            if ((int) $held->expire + ($quantity * (int) $ware->expire * 86400) > \App\Support\DayCount::horizon()) {
                throw new InvalidDurationException('over the ceiling');
            }

            // #423: from the locked row, and relative: its own end + the units bought
            $locked = $this->lockedPack((int) $held->id, 'running');
            $end = (int) $locked->expire + \Modules\Mall\Support\PackDuration::wareDaysFor($ware, $quantity) * 86400;
            if ($end > \App\Support\DayCount::horizon()) {
                throw new InvalidDurationException('over the ceiling');
            }
            $locked->update([
                'num' => $locked->num + $quantity,
                'expire' => $end,
                'price' => $locked->price + $totalPrice,
            ]);

            return (int) $locked->id;
        }

        // unopened (expire null)
        if ((int) $ware->expire === 0) {
            throw new InvalidDurationException('permanent ware');
        }
        // #423: units x the product's duration
        if ((int) $held->days + \Modules\Mall\Support\PackDuration::wareDaysFor($ware, $quantity) > \Modules\Mall\Support\PackDuration::purchaseMaxDays()) {
            throw new InvalidDurationException('over the ceiling');
        }

        $locked = $this->lockedPack((int) $held->id, 'unstarted');
        $days = (int) $locked->days + \Modules\Mall\Support\PackDuration::wareDaysFor($ware, $quantity);
        if ($days > \Modules\Mall\Support\PackDuration::purchaseMaxDays()) {
            throw new InvalidDurationException('over the ceiling');
        }
        $locked->update([
            'num' => $locked->num + $quantity,
            'price' => $locked->price + $totalPrice,
            'days' => $days,
        ]);

        return (int) $locked->id;
    }

    /** What state a pack is in, as far as a purchase over it is concerned. */
    private function kind(Pack $pack): string
    {
        if ($pack->expire === null) {
            return 'unstarted';
        }

        if ((int) $pack->expire === 0) {
            return 'permanent';
        }

        return (int) $pack->expire > now()->timestamp ? 'running' : 'expired';
    }

    /**
     * The pack, read again under lock INSIDE the purchase's transaction (after the payer's users row, which the charge has already taken:
     * users first, packs second). The decision was made from a read before the lock; two purchases at once both read the same pack and each
     * wrote ABSOLUTE values built from what it had read, so the second overwrote the first (two payments, one extension). Everything is
     * computed from this locked row, so each purchase adds to what the other left.
     *
     * @throws PackChangedDuringPurchaseException when the row is gone or is no longer in the state the decision was made for
     */
    private function lockedPack(int $packId, string $expectedKind): Pack
    {
        $locked = Pack::query()->lockForUpdate()->find($packId);

        if (! $locked || $this->kind($locked) !== $expectedKind) {
            throw new PackChangedDuringPurchaseException("pack {$packId} is no longer {$expectedKind}");
        }

        return $locked;
    }
}
