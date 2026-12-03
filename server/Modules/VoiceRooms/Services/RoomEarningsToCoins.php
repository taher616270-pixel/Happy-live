<?php

namespace Modules\VoiceRooms\Services;

use Modules\Wallet\Repositories\ChargeRepository;
use App\Domain\Repositories\UserRepository;
use Modules\Wallet\Enum\UserCoinLogType;
use App\Helpers\Common;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Exception;
use Modules\VoiceRooms\Domain\Repositories\RoomEarningsRepository;

/**
 * A room owner turns the room's earnings into coins (the app's "charge dollar for owner" inside a room). It was a method of the charging
 * service; the room's earnings are this feature's, so it lives here, unchanged.
 */
class RoomEarningsToCoins
{
    public function __construct(
        private readonly ChargeRepository $chargeRepository,
        private readonly RoomEarningsRepository $roomSalaryRepo,
        private readonly UserRepository $userRepository,
    ) {}

    public function create(array $data)
    {
        return $this->chargeRepository->create($data);
    }

    public function chargeCoinsFromOwner($amount, $userId, $toUserUid)
    {
        // whole dollars only: room_target_earnings.cut_amount is INT(11), so a fraction minted coins and the cut rounded to zero
        $amount = self::wholeDollars($amount);

        $userResve = $this->userRepository->searchUser($toUserUid);
        if (! $userResve) {
            throw new Exception('this user not found');
        }

        // MEDIUM-3 ownership: this converts a room's salary into coins for that
        // room's owner (debit and credit are the SAME resolved user). The debited
        // room salary must therefore belong to the authenticated user ($userId).
        // Without this, any caller could pass a victim's uid and burn the
        // victim's withdrawable room salary into non-withdrawable coin_balance.
        if ((int) $userResve->id !== (int) $userId) {
            throw new Exception('this user not found');
        }

        $user_id = $userResve->id;
        $room = $userResve->ownerRoom;

        if (! isset($room)) {
            throw new Exception('room not founded');
        }
        // Fast-fail UX check (unlocked); the authoritative re-check runs under the
        // row lock inside the transaction below.
        $salary = $room->salary;
        if ($salary < $amount) {
            throw new Exception('Low Balance');
        }
        try {
            \DB::beginTransaction();
            // Increment 'coin_balance' column for the user
            $coinPrise = Common::getConf('one_usd_value_in_coins') ?? 50;
            // whole coins, computed in decimal (a float product turned 1.0049 USD at a rate of 1000 into 1004.9999...)
            $coins = (int) \Modules\Wallet\Support\ChargeCoins::for($amount, $coinPrise);
            if ($coins < 1) {
                throw new Exception('this value not allow');
            }
            // the ledger names the receiver's kind as every writer of `charges` stores it ('user' for an app user); users has no user_type
            $userType = 'user';

            $data = [
                'charger_id' => $userId,
                'charger_type' => 'user',
                'user_id' => $user_id,
                'user_type' => $userType,
                'amount' => $coins,
                'usd' => $amount,
                'amount_type' => 2,
                'is_used_transferred' => true,
            ];

            $this->create($data);
            // MEDIUM-3 fix (2026-08-31): lock room_target_earnings + re-check available
            // (salary - cut_amount) under the lock before cutting — prevents
            // concurrent double-spend of the same room salary.
            $this->roomSalaryRepo->lockAndIncrementCutAmount($room->id, $amount);
            // Credit the user already resolved above — re-resolving the raw
            // identifier here could fall back to findById($uid) and treat the
            // public uid as a primary key (wrong receiver).
            // #1045 P2-4: the credit and its coin-ledger line together (the old incrementUserCoins() moved the balance and left no
            // user_coin_logs row, so a room's earnings turned into coins without a trace in the user's coin history)
            CoinCredit::credit($userResve, $coins, UserCoinLogType::APP_CHARGE, 'room_earnings');

            \DB::commit();
            // #910: the coins and their ledger line have committed. The achievement and the invitation commission are side effects: a
            // failure in them is logged, never thrown back as "An error occurred" over a transfer that already happened.
            \App\Support\AfterCommit::guarded(function () use ($userResve, $coins) {
                app(\Modules\Wallet\Support\Recharge\RechargeCommission::class)->book((int) $userResve->id, $coins ?? 0, 0, \Modules\Wallet\Support\Recharge\RechargeCommission::SOURCE_ROOM_EARNINGS);
            }, 'chargeCoinsFromOwner: charge side effects failed after a committed transfer', ['user_id' => $userResve->id, 'coins' => $coins]);

            return true; //
        } catch (Exception $e) {
            \DB::rollBack();
            throw new Exception('An error occurred, please try again later');
        }
    }

    /** a positive whole number of dollars (int, or a string/float with no fraction), else the transfer is refused */
    public static function wholeDollars(mixed $amount): int
    {
        if (is_bool($amount) || (! is_int($amount) && ! is_string($amount) && ! is_float($amount))) {
            throw new Exception('this value not allow');
        }
        $whole = filter_var(is_float($amount) ? (string) $amount : $amount, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($whole === false) {
            throw new Exception('this value not allow');
        }

        return $whole;
    }
}
