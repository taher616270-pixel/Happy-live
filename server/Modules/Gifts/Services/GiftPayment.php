<?php

namespace Modules\Gifts\Services;

use Modules\Gifts\Enums\GiftSourceType;
use Modules\Gifts\Exceptions\GiftNotSendableException;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Modules\Gifts\Entities\UserGift;

/**
 * How a sender pays for a gift — the same three answers wherever it is going.
 *
 * A gift is paid for out of coins, or out of one the sender already owns in the
 * bag. Only the place path ever knew about the bag: the moment endpoint never
 * read the flag, so a send the place made free charged the list price in coins
 * on a post AND left the units sitting in the bag. The sender paid for
 * something he already owned and still owned afterwards.
 *
 * Owner, 2026-09-04: "دي حاجات جايالوه هدية خلاص، ليه يدفع تمنها تاني؟"
 *
 * The three decisions are three methods rather than one charge(), because the
 * place makes them at three different moments: affordability before it looks the
 * place up, the VIP gate after, the debit last. Keeping them apart is what let
 * this move out of GiftLogService without reordering a single throw.
 *
 * Nothing here writes a response. Both throws are typed - NotInfMoneyException
 * for "go recharge", GiftNotSendableException for the two refusals - so each
 * surface keeps its own status codes without catching \Exception and echoing
 * whatever a database error happened to say.
 */
final class GiftPayment
{
    public function __construct(
        private readonly UpdateUserWhenSendGift $wallet,
    ) {}

    /** What the sender is paying with — the value gift_logs.source_type records. */
    public function source($type): GiftSourceType
    {
        return GiftSourceType::fromType($type);
    }

    /**
     * Can the sender pay at all? A bag send needs the units in the bag, a coin
     * send needs the balance. Both are re-checked atomically in charge(); this
     * is the friendly message and the saved round trip.
     *
     * @param int $units total units the send consumes (per receiver x receivers)
     */
    public function assertAffordable(User $user, Gift $gift, $type, int $units, $totalPrice): void
    {
        if ($this->source($type) === GiftSourceType::GIFT) {
            throw_if(
                $this->ownedBagUnits($user, $gift) < $units,
                GiftNotSendableException::class,
                'Not enough gifts in your bag'
            );

            return;
        }

        throw_if(
            $user->coin_balance < $totalPrice,
            NotInfMoneyException::class,
            'Insufficient balance, please go to recharge!'
        );
    }

    /**
     * The VIP level gates BUYING a gift, not spending one you already own: a
     * gift that reached the bag was paid for by whoever bought it, so a bag send
     * of it goes through whatever the sender's level is.
     */
    public function assertVipAllowed(User $user, Gift $gift, $type, int $units): void
    {
        $vipLevel   = $user->UserVip?->level;
        $ownedUnits = $this->source($type) === GiftSourceType::GIFT
            ? $this->ownedBagUnits($user, $gift)
            : 0;

        throw_if(
            @$vipLevel < $gift->vip_level && $ownedUnits < $units,
            GiftNotSendableException::class,
            __('gifts::api.gift_needs_vip', ['level' => (int) $gift->vip_level])
        );
    }

    /**
     * Take the payment. The only thing here that moves coins or inventory.
     *
     * Coins: a conditional UPDATE on `coin_balance >= $totalPrice`, so two concurrent
     * sends cannot both succeed on one balance. Bag: the units are re-read under
     * a row lock and decremented in their own transaction. Either way the check
     * above only saved a round trip; this is what actually decides.
     *
     * @return GiftSourceType to hand to the GiftContext of the place it goes to
     */
    public function charge(User $user, Gift $gift, $type, int $units, $totalPrice): GiftSourceType
    {
        $source    = $this->source($type);
        $sendPrice = (int) $totalPrice;

        if ($source === GiftSourceType::GIFT) {
            $this->wallet->sendFromBagAndRemoveGift($sendPrice, $user, (int) $gift->id, $units);

            return $source;
        }

        // A switched-off gift (or one the weekly job retired, enable 2) is not sold and not sent for coins: the app hides it, but a request names a
        // gift by id. What is already in a user's bag was paid for and stays sendable, so the bag path does not look at it. A gift read through a
        // narrow select that left `enable` out (the feed and place readers already ask for enable = 1) has no such attribute and is not judged here.
        throw_if(
            array_key_exists('enable', $gift->getAttributes()) && (int) $gift->enable !== 1,
            GiftNotSendableException::class,
            __('gifts::api.gift_unavailable')
        );

        // a gift that costs nothing is not sold: it would be sent for free, so it is refused whatever the catalogue says
        throw_if(
            $sendPrice < 1,
            GiftNotSendableException::class,
            __('gifts::api.gift_unavailable')
        );

        // the wallet's debit writes the history line and the ledger line itself, in the same transaction as the coins
        $this->wallet->send($sendPrice, $user, $gift->name);

        return $source;
    }

    /**
     * The sender's unexpired units of one gift, across every row the bag holds
     * for it (a reward inserts a row of its own, so there can be
     * several). `expire` is a number of days from the row's creation, 0 meaning
     * never. An unlocked read: the charge re-reads under a lock and decides.
     */
    private function ownedBagUnits(User $user, Gift $gift): int
    {
        return (int) UserGift::where('user_id', $user->id)
            ->where('gift_id', $gift->id)
            ->where('quantity', '>', 0)
            ->where(function ($query) {
                $query->where('expire', 0)
                    ->orWhereRaw('DATE_ADD(created_at, INTERVAL expire DAY) >= NOW()');
            })
            ->sum('quantity');
    }
}
