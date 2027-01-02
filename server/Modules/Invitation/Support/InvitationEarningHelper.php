<?php

namespace Modules\Invitation\Support;

use Modules\Invitation\Entities\UserEarnInvitation;

class InvitationEarningHelper
{
    /**
     * The most the withdrawal limit may be set to. user_earn_invitations.amount is decimal(20,2) since 1.3.0: the form refuses more than this (the owner rule 11-16: a coin figure holds up to 9e15).
     */
    public const MAX_SETTING = 9000000000000000;

    /**
     * The whole coins an amount pays. users.coin_balance and the coin ledger hold whole coins and each one rounded a fraction
     * its own way (the balance half to even, the ledger up), so a fraction is never paid: it is
     * dropped, row by row, the way the commission is floored when it is booked.
     */
    public static function wholeCoins(mixed $amount): int
    {
        $value = (float) $amount;

        // Below zero is nothing, and above 9e15 a float is no longer a whole number an int holds (PHP wraps it to a negative one).
        return ($value >= 0 && $value < 9.0e15) ? (int) floor($value) : 0;
    }

    /**
     * The rows one extract pays, in the order it takes them: each pays its whole coins, and the first one that would pass the
     * withdrawal limit stops the rest. The screen (summary) and the button (extract) both ask this, so they cannot disagree.
     *
     * @param  iterable<mixed>  $amounts  the open rows' amounts, oldest first
     * @return array{0:int,1:int} how many rows are taken, and the coins they pay
     */
    public static function fitUnderLimit(iterable $amounts, float $limit): array
    {
        $taken = 0;
        $coins = 0;
        foreach ($amounts as $amount) {
            $row = self::wholeCoins($amount);
            if (($coins + $row) > $limit) {
                break;
            }
            $coins += $row;
            $taken++;
        }

        return [$taken, $coins];
    }

    /**
     *
     * @param int $parentId   - الداعي
     * @param int $userId     - المدعو
     * @param string $sourceType - نوع المصدر (charge_percentage: the only one written now)
     * @param float $amount   - مقدار الربح
     * @param float|null $userCharge - قيمة الشحنة (إن وجدت)
     * @param float|null $parentPercentage - نسبة الداعي من الشحنة
     * @param int|null $chargeId - معرف الشحنة
     * @return UserEarnInvitation
     */
    public static function addEarning(
        int $parentId,
        int $userId,
        string $sourceType,
        float $amount,
        ?float $userCharge = null,
        ?float $parentPercentage = null,
        ?int $chargeId = null
    ): UserEarnInvitation {
        return UserEarnInvitation::create([
            'parent_id'         => $parentId,
            'user_id'           => $userId,
            'source_type'       => $sourceType,
            'amount'            => $amount,
            'user_charge'       => $userCharge,
            'parent_percentage' => $parentPercentage,
            'charge_id'         => $chargeId,
            'is_claimed'        => false,
        ]);
    }
}
