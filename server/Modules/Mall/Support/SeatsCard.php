<?php

namespace Modules\Mall\Support;


use App\Exceptions\InvalidDurationException;
use Modules\Mall\Exceptions\SeatsOverMaximumException;
use Modules\Mall\Models\Pack;

/**
 * The CP couple-slots card (a product of type 100).
 *
 * How many couple slots a purchase gives is the PRODUCT's `num` (set on the product in the panel): a "6 couple slots" product is 6
 * couple slots on a new card, and 6 more on a card the buyer already has - never a fixed number. The card is never "used" by
 * anyone (nothing in the app starts it), so it must be running the moment it is granted, or it holds couple slots nobody can
 * ever see: CpProfileService reads only a card that is permanent or not yet over.
 *
 * Every way of getting a card (the CP extend-card route, a reward, a prize) goes through here, so they all agree.
 */
class SeatsCard
{
    public const TYPE = 100;

    /** the most couple slots a card holds */
    public const MAX_SEATS = 15;

    /** CpProfileService maps any other number to 15 couple slots, so only these are a card that means what it says. */
    public const SEATS = [3, 6, 9, 12, 15];

    public static function is(\Illuminate\Database\Eloquent\Model $ware): bool
    {
        return (int) $ware->type === self::TYPE;
    }

    /** The couple slots the product gives, or null when its `num` is not one of the tiers. */
    public static function seatsOf(\Illuminate\Database\Eloquent\Model $ware): ?int
    {
        return in_array((int) $ware->num, self::SEATS, true) ? (int) $ware->num : null;
    }

    /**
     * Would buying this product refuse over the couple slots? A card already at the maximum is never refused (it renews
     * its time only); anything else that would pass the maximum is.
     */
    public static function passesMaximum(int $held, int $seats): bool
    {
        return $held < self::MAX_SEATS && $held + $seats > self::MAX_SEATS;
    }

    /**
     * Grant the card for $days: a new card runs from now; the user's card for this product is renewed - the days add
     * to what it has, the couple slots add the product's couple slots (a card at the maximum renews its time only). Call it inside
     * the caller's transaction, after any debit: the card is read under lock, always, so two grants at once (with or
     * without a card yet) end in ONE card holding both.
     *
     * @param  bool  $strict  true for a purchase: couple slots that would pass the maximum are refused. A reward is never
     *                        refused for that - it is clamped to the maximum, the days still count.
     *
     * @throws InvalidDurationException when the days would pass the duration ceiling
     * @throws SeatsOverMaximumException when $strict and the couple slots would pass the maximum
     */
    public static function grant(int $userId, \Illuminate\Database\Eloquent\Model $ware, int $days, ?string $receiveType = null, bool $strict = false): Pack
    {
        $seats = self::seatsOf($ware);
        if ($seats === null) {
            throw new InvalidDurationException('not a seats card');
        }

        $now = time();
        $pack = Pack::query()->lockForUpdate()->where('user_id', $userId)->where('target_id', $ware->id)->first();

        if ($pack) {
            $held = (int) $pack->use_num;
            if ($strict && self::passesMaximum($held, $seats)) {
                throw new SeatsOverMaximumException("{$held} + {$seats} seats");
            }

            $end = \Modules\Mall\Support\PackDuration::renewedExpire($pack->expire === null ? null : (int) $pack->expire, $pack->days, $days, $now);
            if ($end === null) {
                throw new InvalidDurationException('over the ceiling');
            }

            // a card that had not started has just started: the days it held are now running
            if ($pack->expire === null) {
                $pack->days = (int) round(($end - $now) / 86400);
            }
            $pack->expire = $end;
            $pack->use_num = $held >= self::MAX_SEATS ? $held : min(self::MAX_SEATS, $held + $seats);
            $pack->is_used = 1;
            $pack->using = 1;
            $pack->save();

            return $pack;
        }

        return Pack::query()->create([
            'user_id' => $userId,
            'type' => $ware->type,
            'get_type' => $ware->get_type,
            'target_id' => $ware->id,
            'num' => 1,
            'is_read' => 1,
            'days' => $days,
            'expire' => $now + $days * 86400,
            'use_num' => $seats,
            'is_used' => 1,
            'using' => 1,
            'receive_type' => $receiveType,
        ]);
    }
}
