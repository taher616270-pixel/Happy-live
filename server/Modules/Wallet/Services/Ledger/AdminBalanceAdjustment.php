<?php

namespace Modules\Wallet\Services\Ledger;

use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Helpers\UserCoinLogHelper;
use Modules\Wallet\Entities\Charge;

/**
 * The rule an admin's manual correction of a user's coin balance (`coin_balance_adjustment` on the users screens) follows, in ONE place
 *  P1-3): the two screens that carry the door (ReportUserController, UserSettingController)
 * each had their own copy and neither had a ceiling, a reason, or a row in `charges` - so a correction was invisible to every
 * report built on `charges`, and one POST could move any integer.
 *
 *  - a ceiling on the size of one correction (MAX_COINS, either direction): above it the SERVER refuses with 422 and the code
 *    CONFIRM_REQUIRED_CODE unless the request also carries `confirm_amount` equal to the amount exactly (the admin types the amount
 *    a second time in a second dialog); no token and no cache. Past ABSOLUTE_MAX_COINS nothing passes, confirmed or not;
 *  - a reason (10 to 255 characters), mandatory, kept on the charges row only (admin_note): the ledger line says just
 *    'admin_adjustment', because user_coin_logs.item_name is what the user sees in their coin history;
 *  - one `charges` row (charger_type 'adjustment', usd 0: it is not revenue, so revenue reports that count 'dash'/'agency'
 *    charges do not move) next to the user_coin_logs line, written in the caller's transaction.
 */
final class AdminBalanceAdjustment
{
    /** the size of one correction above which the admin types the amount a second time (about $20,000 at $1 = 50 million coins); below ABSOLUTE_MAX_COINS an admin may charge any amount */
    public const MAX_COINS = 1_000_000_000_000;

    /** a correction of dollars above this many dollars is typed twice (dollars are real money: the coin threshold would never ask) */
    public const USD_CONFIRM_ABOVE = 10_000;

    /** BIGINT margin: the one bound a confirmation cannot lift (same bound as LedgerKey::MAX_COINS_PER_CALL). */
    public const ABSOLUTE_MAX_COINS = 9_000_000_000_000_000;

    /** Balance columns narrower than BIGINT: a correction whose result passes the column is refused with 422, never left to the database (500). */
    public const COLUMN_MAX = [];

    public const COLUMN_LIMIT_CODE = 'balance_column_limit_exceeded';

    public const CONFIRM_FIELD = 'confirm_amount';

    public const CONFIRM_REQUIRED_CODE = 'confirm_amount_required';

    /** the code of the refusal of a deduction that is not a positive whole number: an admin only DEDUCTS a user's coins (owner decision), by typing how many */
    public const DEDUCTION_INVALID_CODE = 'coin_deduction_invalid';

    /** the code of the refusal of an admin increase of a diamond or dollar column (owner decision 11-13: an admin adds COINS only) */
    public const INCREASE_FORBIDDEN_CODE = 'admin_increase_forbidden';

    /**
     * The columns an admin never increases, by any screen: every kind of diamond (the user's, the host's monthly and total), every
     * dollar figure of a user, and the points (`points`, `total_points`; owner decision 11-14), and the charge totals (`total_charge_coins` feeds the charge king's real-money prizes, `sub_charger_coins` is a charge figure: an admin charges and deducts only). A deduction of a column that has a ledger line is allowed (exchange_diamonds); the rest are not on any
     * correction form at all. The ONE list: a screen refuses through refuseIncreases(), never with a list of its own.
     */
    public const NO_INCREASE_COLUMNS = [
        'exchange_diamonds',
        'diamond_balance',
        'total_diamond_received',
        'monthly_diamond_received',
        'monthly_diamond_send',
        'total_diamond_send',
        'user_diamonds',
        'points',
        'total_points',
        'total_charge_coins',
        'sub_charger_coins',
        'old_usd',
        'target_usd',
        'target_token_usd',
    ];

    /**
     * The 422 an admin gets for an increase of a diamond or dollar column, or null when no delta of the list raises one.
     * `$deltas` is column => signed delta (what the balance would take); a column outside NO_INCREASE_COLUMNS is not judged here. A value that is not a number (not null or empty text, not int, float or numeric text) is refused as a raise.
     *
     * @param  array<string, int|float|string|null>  $deltas
     */
    public static function refuseIncreases(array $deltas): ?\Illuminate\Http\JsonResponse
    {
        $raised = [];
        foreach ($deltas as $column => $delta) {
            if (! in_array($column, self::NO_INCREASE_COLUMNS, true)) {
                continue;
            }
            // nothing typed is nothing to change; a number is judged by its sign; ANYTHING else (true, an array, text) is refused: a JSON `true`
            // passes Laravel's `integer` rule and the writers cast it with (int), which is +1 on every request
            if ($delta === null || (is_string($delta) && trim($delta) === '')) {
                continue;
            }
            $isNumber = is_int($delta) || is_float($delta) || (is_string($delta) && is_numeric($delta));
            if (! $isNumber || (float) $delta > 0) {
                $raised[] = $column;
            }
        }
        if ($raised === []) {
            return null;
        }
        $message = __('wallet::wallet.admin_cannot_increase');

        return response()->json([
            'code' => self::INCREASE_FORBIDDEN_CODE,
            'message' => $message,
            'errors' => array_fill_keys(array_map(fn ($c) => $c . '_adjustment', $raised), [$message]),
        ], 422);
    }

    public const MIN_REASON_LENGTH = 10;

    public const MAX_REASON_LENGTH = 255;

    /** The coin-history line (shown to the user) never carries the admin's reason; the reason lives on the charges row only. */
    public const LEDGER_ITEM_NAME = 'admin_adjustment';

    public static function reasonIsValid(?string $reason): bool
    {
        $length = mb_strlen(trim((string) $reason));

        return $length >= self::MIN_REASON_LENGTH && $length <= self::MAX_REASON_LENGTH;
    }

    public static function withinCeiling(int|float $delta): bool
    {
        return abs($delta) <= self::MAX_COINS;
    }

    /**
     * May this correction go through? Within the ceiling: yes. Above it: only when `$confirm` is the amount typed again, equal
     * to the digit (an integer amount is compared as a decimal string, so no float rounding can make two different amounts
     * equal), and never past ABSOLUTE_MAX_COINS.
     */
    public static function amountConfirmed(int|float $delta, mixed $confirm, ?int $confirmAbove = null): bool
    {
        if (abs($delta) > self::ABSOLUTE_MAX_COINS) {
            return false;
        }
        if (abs($delta) <= ($confirmAbove ?? self::MAX_COINS)) {
            return true;
        }
        if (! is_string($confirm) && ! is_int($confirm) && ! is_float($confirm)) {
            return false;
        }
        $typed = trim((string) $confirm);
        if (is_int($delta) || floor($delta) === $delta) {
            if (preg_match('/^[+-]?\d+$/', $typed) !== 1) {
                return false;
            }
            $sign = $typed[0] === '-' ? '-' : '';
            $digits = ltrim(ltrim($typed, '+-'), '0');

            return $sign . $digits === (is_int($delta) ? (string) $delta : sprintf('%.0f', $delta));
        }

        return is_numeric($typed) && (float) $typed === (float) $delta;
    }

    /** the balance a correction would leave passes the column's own width, or passes the largest balance any wallet holds (ABSOLUTE_MAX_COINS) */
    public static function exceedsColumn(string $column, int|float $resultingValue): bool
    {
        return $resultingValue > self::ABSOLUTE_MAX_COINS || (isset(self::COLUMN_MAX[$column]) && $resultingValue > self::COLUMN_MAX[$column]);
    }

    /** @param  array<int, string>  $columns */
    public static function columnLimitBody(array $columns): array
    {
        $message = __('This correction would take :column above the largest value the balance can hold.', ['column' => implode(', ', $columns)]);

        return [
            'code' => self::COLUMN_LIMIT_CODE,
            'message' => $message,
            'errors' => array_fill_keys(array_map(fn ($c) => $c . '_adjustment', $columns), [$message]),
        ];
    }

    /** The 422 body every door answers with when a correction above the ceiling is not confirmed. */
    /**
     * What an admin typed in the coin deduction field, as the delta the balance takes: the field says how many coins to TAKE, so a positive whole number N is the delta -N.
     * Nothing typed (null or an empty string) is null: nothing to change. Zero, a negative, a fraction, a sign or any other text is a refusal, never a guess of the sign.
     * The one reader of the field: every screen that carries it calls this.
     *
     * @throws \InvalidArgumentException
     */
    public static function deductionDelta(mixed $submitted): ?int
    {
        if ($submitted === null || (is_string($submitted) && trim($submitted) === '')) {
            return null;
        }
        $digits = is_int($submitted) ? (string) $submitted : (is_string($submitted) ? trim($submitted) : '');
        if (preg_match('/^[1-9][0-9]{0,15}\z/', $digits) !== 1) {
            throw new \InvalidArgumentException('the deduction is a positive whole number of coins');
        }

        return -(int) $digits;
    }

    public static function deductionInvalidBody(string $field): array
    {
        return [
            'code' => self::DEDUCTION_INVALID_CODE,
            'message' => __('wallet::wallet.coin_deduction_invalid'),
            'errors' => [$field => [__('wallet::wallet.coin_deduction_invalid')]],
        ];
    }

    public static function confirmationBody(string $field): array
    {
        return [
            'code' => self::CONFIRM_REQUIRED_CODE,
            'message' => __('This amount is above the ceiling for one correction. Type the same amount again to confirm it.'),
            'errors' => [$field => [__('This amount is above the ceiling for one correction. Type the same amount again to confirm it.')]],
        ];
    }

    /**
     * Write the ledger line and the charges row of a correction that has ALREADY been applied to users.coin_balance, inside the caller's
     * transaction. `$balanceBefore` is the balance the delta was applied to.
     */
    public static function record(int $userId, int|float $delta, int|float $balanceBefore, string $reason, int $adminId, ?string $userType = null): void
    {
        if ($delta > 0) {
            throw new \InvalidArgumentException('an admin only deducts coins: an increase is a charge at the coin price, never a correction');
        }
        $reason = trim($reason);

        $logId = UserCoinLogHelper::logByType($userId, (float) $delta, (float) $balanceBefore, UserCoinLogType::ADMIN_ADJUSTMENT, self::LEDGER_ITEM_NAME);
        CoinLedger::record(new LedgerEntry(
            $userId, (int) round($delta), (int) round($balanceBefore + $delta), UserCoinLogType::ADMIN_ADJUSTMENT, null, $logId, null, null, null, $adminId, null, null, true
        ));

        self::recordCharge($userId, $delta, $balanceBefore, $reason, $adminId, $userType);
    }

    /** the charges row of a correction (its reason is what the user's charge report shows); the ledger line is written by the caller */
    public static function recordCharge(int $userId, int|float $delta, int|float $balanceBefore, string $reason, int $adminId, ?string $userType = null): void
    {
        $reason = trim($reason);
        $charge = new Charge();
        $charge->charger_id = $adminId;
        $charge->charger_type = 'adjustment';
        $charge->user_id = $userId;
        $charge->user_type = $userType ?? 'user';
        $charge->amount = $delta;
        $charge->usd = 0;
        $charge->balance_before = $balanceBefore;
        $charge->admin_note = $reason;
        $charge->save();
    }
}
