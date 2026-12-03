<?php

namespace Modules\Gifts\Services;

use Modules\Gifts\Exceptions\GiftNotSendableException;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\Gifts\Support\GiftDiamonds;
use App\Models\User;
use Modules\Gifts\Entities\UserGift;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UpdateUserWhenSendGift
{
    /**
     * One receiver of a feed gift (reel, moment). $batchKey is the key SendGiftService::send() returned for the send: it makes the exp
     * of a repeated call count once (a replayed job must not pay twice), so it is required.
     */
    public function update(int $totalCoins, User $receivedUser, string $batchKey)
    {
        // The receiver's diamonds (exchangeable or a host's, by agency) are the diamond owner's: GiftDiamonds asks it.
        GiftDiamonds::credit([$receivedUser->id], $totalCoins);

        // Stamp the gift's SEND time so the queued bucket write books the
        // diamonds to the month the gift was actually sent in (a 23:59 gift
        // processed at 00:00 must not land in the new month).
        //
        // RESOLVED ONCE. The unit accrual below has to be dated by the same
        // instant this is - they write the two halves of one fact, the monthly
        // bucket and the offset that corrects it - and two calls to now() are
        // two instants, which on the stroke of midnight is exactly the
        // disagreement the two of them exist to avoid.
        $sentAt = now()->getTimestamp();

        // After the commit, queued and idempotent (the owner fixes the dedupe key once, at dispatch): the month bucket of the send time.
        // users.agency_id is nullable; 0 already means "no agency".
        GiftDiamonds::bookMonthLater($receivedUser->id, $totalCoins, $sentAt, (int) ($receivedUser->agency_id ?? 0));

        $this->queueUnitTargetAccrual($receivedUser, $totalCoins, $sentAt);

        $this->awardReceived((int) $receivedUser->id, $totalCoins, $batchKey);
    }

    public function updateUsers(int $totalCoins, array $userIds, ?int $sentAt, string $batchKey)
    {
        sort($userIds);

        // Ascending by id: the exp award takes each user's row lock, so two sends to overlapping receivers queue instead of deadlocking.
        $usersById = User::whereIn('id', $userIds)
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        if ($usersById->isEmpty()) {
            return;
        }

        GiftDiamonds::credit($usersById->keys()->all(), $totalCoins);

        // One INSERT .. ON DUPLICATE for the whole place instead of one per mic.
        $agencyByUser = [];

        foreach ($usersById as $user) {
            $this->awardReceived((int) $user->id, $totalCoins, $batchKey);

            $agencyByUser[$user->id] = (int) ($user->agency_id ?? 0);

            $this->queueUnitTargetAccrual($user, $totalCoins, $sentAt);
        }

        GiftDiamonds::bookMonth($agencyByUser, $totalCoins, $sentAt);
    }

    /**
     * The exp of what a gift sender spent: the levels feature (when installed) turns coins into wealth exp, checks the level and says so
     * if it moved. Once per send: $batchKey is the key SendGiftService::send() returned, so a repeat of the same send earns nothing.
     * A User passed in is refreshed so what the caller shows of it (the level) is the one after the award.
     */
    public function awardSent(User|int $sender, int $totalCoins, string $batchKey): void
    {
        $given = $this->award($sender instanceof User ? (int) $sender->id : $sender, 'wealth', 'gifts.sent', $totalCoins, 'gift:' . $batchKey);
        if ($given > 0 && $sender instanceof User) {
            $sender->refresh();
        }
    }

    /**
     * What the sender spent counts toward his gift medals (the add-on answers gift_medals.add_sent; without it nobody answers and nothing is
     * kept). Told after the commit, so a send that rolled back counts nothing; a failure of the medal never undoes or fails a paid gift.
     * A gift medal is about ONE gift: the coins are told with the gift they were spent on ($totalCoins is the value of that gift's send;
     * a send of another gift is another call). No gift id, nothing to attribute: nothing is told.
     */
    public function recordSentMedal(User|int $sender, int $totalCoins, int $giftId): void
    {
        if ($totalCoins <= 0 || $giftId <= 0) {
            return;
        }
        $senderId = $sender instanceof User ? (int) $sender->id : $sender;
        DB::afterCommit(function () use ($senderId, $totalCoins, $giftId) {
            try {
                \App\Support\FeatureCalls::call('gift_medals.add_sent', null, $senderId, $totalCoins, $giftId);
            } catch (\Throwable $e) {
                Log::error('gift_medals.add_sent failed after a committed gift', ['sender_id' => $senderId, 'coins' => $totalCoins, 'gift_id' => $giftId, 'exception' => $e]);
            }
        });
    }

    /** What a gift receiver is credited: charm exp, once per (send, receiver). */
    public function awardReceived(int $receiverId, int $totalCoins, string $batchKey): void
    {
        $this->award($receiverId, 'charm', 'gifts.received', $totalCoins, 'gift:' . $batchKey . ':' . $receiverId);
    }

    /**
     * The one door exp goes through (FeatureCalls levels.award_exp). Without the levels feature nobody answers and it is 0.
     * A failure of the award must not undo the gift: it is logged, except a QueryException inside the money transaction, which may
     * have rolled the whole transaction back server-side and so must reach DB::transaction.
     */
    private function award(int $userId, string $ladder, string $source, int $coins, string $key): int
    {
        try {
            return (int) \App\Support\FeatureCalls::call('levels.award_exp', 0, $userId, $ladder, $source, $coins, $key);
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0
                && $e instanceof \Illuminate\Database\QueryException) {
                throw $e;
            }

            Log::build([
                'driver' => 'single',
                'path' => storage_path('logs/diamond_upgrade.log'),
            ])->error("Error awarding {$ladder} exp for user {$userId}: " . $e->getMessage());

            return 0;
        }
    }

    /**
     * Count these diamonds toward the receiver's unit target, if that is the system the app is running. The UnitTargets port answers
     * for whichever feature owns the targets; without it nothing happens (not a query, not a job).
     *
     * THE ONE PLACE DIAMONDS ARE RECEIVED. update() and updateUsers() credit the diamonds and write the
     * monthly_diamond_receives bucket for every gift, from every surface - place, reel, moment, private. Hanging the unit counter off
     * the same two calls is what makes "every diamond the host receives counts, from any source" true by construction rather than
     * by a list of call sites somebody has to keep complete.
     */
    private function queueUnitTargetAccrual(User $receiver, int $totalCoins, ?int $sentAt): void
    {
        \App\Support\FeatureCalls::call('unit_targets.accrue_gift', null, $receiver, $totalCoins, $sentAt);
    }

    /**
     * The sender pays $totalCoins for a gift. In one transaction: the wallet's own debit statement takes the coins (CoinDebit::chargeMerged: the conditional UPDATE every paid path trusts; a balance that does not cover the price - the pre-check in GiftPayment::assertAffordable() read a
     * stale one - is refused with the required/available numbers the client shows, and nothing is written), the coin ledger pair of the movement is
     * written (CoinLedger::record, the sender's leg with the balance after), the user's history line is booked (the gift type's own queued, merged line:
     * a gift is the commonest movement, it never costs a row of its own), and the month's sent counter moves. CoinDebit::charge cannot carry a
     * gift: it claims a per-row key on the history line and the gift line is merged by a job, so it refuses the type.
     */
    public function send(int $totalCoins, User $senderUser, ?string $itemName = null)
    {
        DB::transaction(function () use ($totalCoins, $senderUser, $itemName) {
            if ($totalCoins < 0) {
                throw new \Modules\Wallet\Exceptions\NotInfMoneyException(__('Invalid amount'));
            }
            if ($totalCoins > 0) {
                \Modules\Wallet\Services\Ledger\CoinDebit::chargeMerged($senderUser, $totalCoins, \Modules\Wallet\Enum\UserCoinLogType::GIFT, $itemName);
            }

            DB::table('users')->where('id', $senderUser->id)->update([
                'monthly_diamond_send' => DB::raw("monthly_diamond_send + {$totalCoins}"),
            ]);
        });

        return $senderUser;
    }

    public function sendFromBagAndRemoveGift(int $totalCoins, User $senderUser, int $giftId, int $number)
    {
        return DB::transaction(function () use ($totalCoins, $senderUser, $giftId, $number) {
            $user = User::where('id', $senderUser->id)->lockForUpdate()->first();

            if (!$user) {
                throw new \Exception("User not found");
            }

            // EVERY live row of this gift in the bag, under a row lock (#936).
            // The bag can hold several rows for one (user, gift) - each reward
            // reward inserts its own - so the units owned are their SUM, and a
            // send that is covered takes from the row that expires soonest first,
            // the never-expiring rows last. Rows are locked in one fixed order
            // (soonest expiry, then id), so two concurrent sends queue on them
            // instead of deadlocking.
            //
            // This read, not the pre-check in GiftPayment::assertAffordable(),
            // decides: that one ran without a lock, so two sends of 2 from a bag
            // of 3 both passed it. The old charge then asked only `quantity > 0`
            // before `quantity -= number` and deleted whatever went negative -
            // 4 units out of 3, each credited to the receiver as diamonds
            // (measured by the money review on MariaDB, 2026-10-09).
            $rows = UserGift::where('user_id', $user->id)
                ->where('gift_id', $giftId)
                ->where('quantity', '>', 0)
                ->where(function ($query) {
                    $query->where('expire', 0)
                        ->orWhereRaw('DATE_ADD(created_at, INTERVAL expire DAY) >= NOW()');
                })
                ->orderByRaw('expire = 0 ASC, DATE_ADD(created_at, INTERVAL expire DAY) ASC, id ASC')
                ->lockForUpdate()
                ->get();

            throw_if(
                (int) $rows->sum('quantity') < $number,
                GiftNotSendableException::class,
                'Not enough gifts in your bag'
            );

            $updateData = [
                'monthly_diamond_send' => DB::raw("monthly_diamond_send + {$totalCoins}"),
            ];

            DB::table('users')->where('id', $user->id)->update($updateData);

            $remaining = $number;
            foreach ($rows as $row) {
                if ($remaining <= 0) {
                    break;
                }

                $take = min((int) $row->quantity, $remaining);

                // Conditional, like the coin debit in send(): the row cannot go
                // below zero even if the locked read above were ever wrong.
                $affected = UserGift::whereKey($row->id)
                    ->where('quantity', '>=', $take)
                    ->update([
                        'quantity'   => DB::raw("quantity - {$take}"),
                        'updated_at' => now(),
                    ]);

                throw_if($affected !== 1, GiftNotSendableException::class, 'Not enough gifts in your bag');

                if ((int) $row->quantity === $take) {
                    UserGift::whereKey($row->id)->delete();
                }

                $remaining -= $take;
            }

            // The loop must have covered the whole send; if the locked read and
            // the SUM above ever disagreed, nothing is booked (the transaction
            // rolls back the rows already taken).
            throw_if($remaining > 0, GiftNotSendableException::class, 'Not enough gifts in your bag');

            $user->refresh();

            return $user;
        });
    }
}
