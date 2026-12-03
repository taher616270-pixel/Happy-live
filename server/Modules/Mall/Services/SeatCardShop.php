<?php

declare(strict_types=1);

namespace Modules\Mall\Services;

use Modules\Mall\Contracts\SeatCards;
use App\Exceptions\InvalidDurationException;
use Modules\Mall\Exceptions\InsufficientBalanceException;
use Modules\Mall\Exceptions\SeatsOverMaximumException;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Modules\Mall\Support\SeatsCard;
use Modules\Mall\Support\StorePayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Mall\Models\Pack;

/**
 * The couple-slots card (a ware of type 100) as the couples feature sees it, through the SeatCards port: what the user holds, what is on offer
 * and the sale. The sale moved here whole from the couples feature (its ExtendCardService), with the same checks in the same order.
 */
final class SeatCardShop implements SeatCards
{
    public function held(int $userId, ?int $price = null): array
    {
        $pack = Pack::where('user_id', $userId)
            ->where('type', SeatsCard::TYPE)
            ->where(function ($q) {
                $q->where('expire', 0)->orWhere('expire', '>=', time());
            })
            ->orderBy('target_id', 'desc')
            ->first();

        if (! $pack) {
            return ['seats' => 3, 'product' => $this->product(Ware::select('id', 'price', 'num')->where('type', SeatsCard::TYPE)->where('get_type', SeatsCard::TYPE)->where('num', 6)->first(), $price)];
        }

        if (in_array((int) $pack->use_num, [3, 6, 9, 12], true)) {
            return ['seats' => (int) $pack->use_num, 'product' => $this->product(Ware::where('id', $pack->target_id)->first(), $price)];
        }

        return ['seats' => SeatsCard::MAX_SEATS, 'product' => null];
    }

    public function expiredCount(int $userId): int
    {
        return Pack::query()
            ->where('user_id', $userId)
            ->where('expire', '<', time())
            ->where('expire', '!=', 0)
            ->where('type', SeatsCard::TYPE)
            ->count();
    }

    public function sell(User $user, int $productId, ?int $price = null): array
    {
        // on sale as a card, like held() reads it: a stopped product, or one only given as a prize, is not sold
        $ware = Ware::query()->where('enable', 1)->whereIn('get_type', [4, 6, SeatsCard::TYPE])->find($productId);
        // this sells the couple-slots card and nothing else: any other product used to be bought here for a fixed 30 days instead of its own duration (#420)
        if (! $ware || ! SeatsCard::is($ware)) {
            return ['result' => self::NO_SUCH_PRODUCT];
        }

        // a price handed in by the caller (the couples feature's own setting) is the price of the card held() offers that user, and of that card only:
        // on any other product (a bigger card, a longer one) it would sell it for the wrong price
        if ($price !== null && (int) (($this->held((int) $user->id)['product']['id'] ?? 0)) !== (int) $ware->id) {
            return ['result' => self::NO_SUCH_PRODUCT];
        }

        // null keeps the product's own price
        $price = (int) ($price ?? $ware->price);

        if (! StorePayment::open() || $price < 1) {
            return ['result' => self::NO_SUCH_PRODUCT];
        }

        // a level-locked product is sold to a holder of that VIP level only, like every other sale of a ware, and before any coin is looked at
        if (! WareLevelGate::allows((int) $user->id, $ware)) {
            return ['result' => self::LEVEL_REQUIRED, 'level' => (int) $ware->level];
        }

        $balance = StorePayment::balance($user);
        if ($price > $balance) {
            return ['result' => self::NOT_ENOUGH_COINS, 'required' => $price, 'available' => $balance];
        }

        // the card lasts as long as the product says (set on the product in the panel), not a fixed 30 days; a card with no duration is not sold (#425)
        $expire = \Modules\Mall\Support\PackDuration::wareDays($ware);
        if ($expire === null) {
            Log::error('SeatCardShop: ware has no duration', ['ware_id' => $ware->id, 'expire' => $ware->expire]);

            return ['result' => self::NO_SUCH_PRODUCT];
        }

        // the couple slots are the product's own number (3/6/9/12/15 on the product in the panel), not a fixed step
        $seats = SeatsCard::seatsOf($ware);
        if ($seats === null) {
            Log::error('SeatCardShop: ware has no valid seats number', ['ware_id' => $ware->id, 'num' => $ware->num]);

            return ['result' => self::NO_SUCH_PRODUCT];
        }

        $existingPack = Pack::where('user_id', $user->id)->where('target_id', $ware->id)->first();

        if ($existingPack) {
            // refused here, before any coin moves: couple slots that would pass the maximum (a card already AT the maximum
            // still renews its time, without couple slots), and days that would pass the ceiling
            if (SeatsCard::passesMaximum((int) $existingPack->use_num, $seats)) {
                return ['result' => self::OVER_MAXIMUM_SEATS];
            }

            if (\Modules\Mall\Support\PackDuration::renewedExpire($existingPack->expire === null ? null : (int) $existingPack->expire, $existingPack->days, $expire, time()) === null) {
                return ['result' => self::OVER_MAXIMUM_DURATION];
            }
        }

        // Paid for before the chairs are granted, and both in one transaction: the wallet call takes the coins in one conditional statement and
        // answers null when the balance is short, which rolls the card back with it. The card is read under lock AFTER the debit, always, so
        // two first purchases at once end in ONE card holding both.
        try {
            DB::transaction(function () use ($user, $ware, $expire, $price) {
                $charge = StorePayment::charge($user, $price, (string) $ware->name, 'seatcard:' . Str::uuid());
                if ($charge === null) {
                    throw new InsufficientBalanceException($price, StorePayment::balance($user));
                }

                SeatsCard::grant((int) $user->id, $ware, $expire, 'extend-card-ware', strict: true);
            }, attempts: 3);
        } catch (SeatsOverMaximumException) {
            // the card changed since the check above ran (the debit rolled back with it): the same answer
            return ['result' => self::OVER_MAXIMUM_SEATS];
        } catch (InvalidDurationException) {
            return ['result' => self::OVER_MAXIMUM_DURATION];
        } catch (InsufficientBalanceException $e) {
            return ['result' => self::NOT_ENOUGH_COINS, 'required' => $e->required, 'available' => $e->available];
        }

        return ['result' => self::SOLD];
    }

    /** @return array{id:int,price:int,num:int}|null */
    private function product(?Ware $ware, ?int $price = null): ?array
    {
        // a caller's price below 1 is no price: no free card is offered
        if (! $ware || ($price !== null && $price < 1)) {
            return null;
        }

        return ['id' => (int) $ware->id, 'price' => StorePayment::open() ? (int) ($price ?? $ware->price) : 0, 'num' => (int) $ware->num];
    }
}
