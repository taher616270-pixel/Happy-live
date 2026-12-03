<?php

namespace Modules\Wallet\Admin\Controllers;

use App\Http\Controllers\Controller;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\User;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Enum\UserDiamondLogType;
use Modules\Wallet\Helpers\WalletHelper;
use Modules\Wallet\Services\Ledger\AdminBalanceAdjustment;
use Modules\Wallet\Services\Ledger\CoinDebit;
use Modules\Wallet\Services\Ledger\CoinLedger;

/**
 * The profile's "deduct balance" (POST admin/users/{id}/deduct-balance, gate wallet.deduct-user-balance): the one way an administrator lowers a user's balance by hand.
 * It replaces the Balance Correction page. An administrator only takes: the amount is a positive number and the balance goes DOWN by it, never up
 * (anything that is not a positive number is a 422), so no path of the panel raises coins, diamonds, dollars or points. Coins are raised by a charge at the coin price.
 *
 * One of four balances: coins (users.coin_balance: ledger line + charges row, AdminBalanceAdjustment::record), user diamonds (users.exchange_diamonds: its own
 * ledger line), dollars (the dollar wallet, WalletHelper::adjustPaid + a usd line in the coin ledger) and points (users.points). Each is taken under the row lock with the
 * test "enough to take" inside the UPDATE itself, so two administrators cannot take the same balance twice. A reason is required; an amount above the ceiling of
 * one correction must be typed twice (`confirm_amount`). A deleted account is refused (its balance is given up at the delete, nothing is taken by hand).
 */
class DeductBalanceController extends Controller
{
    public const UNITS = ['coins', 'diamonds', 'dollars', 'points'];

    public function __invoke(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $admin = Admin::user();
        if ($admin === null || (! $admin->can('*') && ! $admin->can('wallet.deduct-user-balance'))) {
            abort(403);
        }

        $unit = $request->input('unit');
        if (! is_string($unit) || ! in_array($unit, self::UNITS, true)) {
            return $this->forThePage($request, $this->refuse('unit_invalid', __('wallet::wallet.deduct_unit_invalid')));
        }
        $amount = $this->amountOf($unit, $request->input('amount'));
        if ($amount === null) {
            return $this->forThePage($request, $this->refuse('deduction_invalid', __('wallet::wallet.deduct_amount_invalid')));
        }
        $reason = trim((string) $request->input('reason'));
        if (! AdminBalanceAdjustment::reasonIsValid($reason)) {
            return $this->forThePage($request, $this->refuse('reason_required', __('A reason is required for a coin correction.')));
        }
        // the ceiling of one correction: dollars are compared by their whole part, the rest by their count
        if (! AdminBalanceAdjustment::amountConfirmed((int) ($unit === 'dollars' ? floor((float) $amount) : $amount), $request->input(AdminBalanceAdjustment::CONFIRM_FIELD), $unit === 'dollars' ? AdminBalanceAdjustment::USD_CONFIRM_ABOVE : null)) {
            return $this->forThePage($request, response()->json(AdminBalanceAdjustment::confirmationBody(AdminBalanceAdjustment::CONFIRM_FIELD), 422));
        }

        $key = $request->input('key');
        if (! is_string($key) || ! Str::isUuid($key)) {
            return $this->forThePage($request, $this->refuse('key_required', __('wallet::wallet.deduct_key_required')));
        }
        $key = 'admin-deduct:' . $unit . ':' . strtolower($key);

        $result = DB::transaction(function () use ($id, $unit, $amount, $reason, $admin, $key) {
            $row = DB::table('users')->where('id', $id)->lockForUpdate()->first(['id', 'deleted_at', 'coin_balance', 'exchange_diamonds', 'points']);
            if ($row === null) {
                return 'gone';
            }
            if ($row->deleted_at !== null) {
                return 'deleted';
            }

            // the same press twice (the key is one per opening of the dialog) is read BEFORE the balance: the second one finds the first one's line under the row lock
            $signed = -($unit === 'dollars' ? (int) bcmul((string) $amount, '10000', 0) : (int) $amount);
            $taken = $this->lineOf($unit, $id, $key);
            if ($taken !== null) {
                return $taken === $signed ? 'replayed' : 'key_conflict';
            }

            return match ($unit) {
                'coins' => $this->takeCoins($id, (int) $amount, (int) $row->coin_balance, $reason, (int) $admin->getKey(), $key),
                'diamonds' => $this->takeDiamonds($id, (int) $amount, (int) $row->exchange_diamonds, $reason, (int) $admin->getKey(), $key),
                'points' => $this->takePoints($id, (int) $amount, (int) $row->points, $reason, (int) $admin->getKey(), $key),
                'dollars' => $this->takeDollars($id, (string) $amount, $reason, (int) $admin->getKey(), $key),
            };
        });

        // the profile's cached data is read again after the balance moved (as the report user and the charge action do), once the change is committed
        if ($result === 'done' || $result === 'replayed') {
            Cache::forget("data_user_{$id}");
        }

        $answer = match ($result) {
            'gone' => response()->json(['status' => false, 'message' => __('wallet::wallet.deduct_user_gone')], 404),
            'deleted' => $this->refuse('account_deleted', __('wallet::wallet.account_deleted_no_correction')),
            'short' => $this->refuse('insufficient_balance', __('wallet::wallet.deduct_not_enough')),
            'key_conflict' => $this->refuse('key_conflict', __('wallet::wallet.deduct_key_conflict')),
            'replayed' => response()->json(['status' => true, 'unit' => $unit, 'replayed' => true, 'message' => __('wallet::wallet.deduct_done')]),
            default => response()->json(['status' => true, 'unit' => $unit, 'message' => __('wallet::wallet.deduct_done')]),
        };

        return $this->forThePage($request, $answer);
    }

    /** the profile's form posts as a page (a redirect back with the message); a script that asks for JSON gets the JSON as it is */
    private function forThePage(Request $request, JsonResponse $answer): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return $answer;
        }
        $body = $answer->getData(true);
        admin_toastr((string) ($body['message'] ?? ''), ($body['status'] ?? false) ? 'success' : 'error');

        return back();
    }

    /** a positive whole number (coins, diamonds, points) or a positive amount of dollars with at most two decimals, as a plain string; null for anything else */
    private function amountOf(string $unit, mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }
        $text = trim((string) $value);
        $pattern = $unit === 'dollars' ? '/^(?:[1-9]\d{0,11}|0)(?:\.\d{1,2})?\z/D' : '/^[1-9]\d{0,15}\z/D';
        if (preg_match($pattern, $text) !== 1 || ($unit === 'dollars' && bccomp($text, '0', 2) <= 0)) {
            return null;
        }

        return $text;
    }

    private function refuse(string $code, string $message): JsonResponse
    {
        return response()->json(['status' => false, 'code' => $code, 'message' => $message], 422);
    }

    /** the amount of the line this key already holds for this balance (signed, the dollars in 1/10000), or null when the key is free */
    private function lineOf(string $unit, int $userId, string $key): ?int
    {
        $table = match ($unit) {
            'coins' => 'user_coin_logs',
            'diamonds' => 'f_wallet__diamond_logs',
            'points' => 'f_wallet__points_logs',
            'dollars' => CoinLedger::TABLE,
        };
        $query = DB::table($table)->where('user_id', $userId)->where('idempotency_key', $key);
        if ($unit === 'dollars') {
            $query->where('unit', 'usd')->where('leg_no', 1);
        }
        $amount = $query->value('amount');

        return $amount === null ? null : (int) round((float) $amount);
    }

    private function takeCoins(int $userId, int $amount, int $balance, string $reason, int $adminId, string $key): string
    {
        // the test is before the debit, under the row lock: the balance is never taken below zero (CoinDebit's own UPDATE tests it again)
        if ($balance < $amount) {
            return 'short';
        }
        CoinDebit::charge(User::findOrFail($userId), $amount, UserCoinLogType::ADMIN_ADJUSTMENT, $key, AdminBalanceAdjustment::LEDGER_ITEM_NAME, $adminId, $reason);
        AdminBalanceAdjustment::recordCharge($userId, -$amount, $balance, $reason, $adminId);

        return 'done';
    }

    private function takeDiamonds(int $userId, int $amount, int $balance, string $reason, int $adminId, string $key): string
    {
        $taken = DB::update('UPDATE users SET exchange_diamonds = exchange_diamonds - ?, updated_at = ? WHERE id = ? AND exchange_diamonds >= ?', [$amount, now(), $userId, $amount]);
        if ($taken !== 1) {
            return 'short';
        }
        DB::table('f_wallet__diamond_logs')->insert([
            'user_id' => $userId, 'type' => UserDiamondLogType::ADMIN_ADJUSTMENT->value, 'amount' => -$amount, 'balance_before' => $balance, 'coins' => 0,
            'actor_admin_id' => $adminId, 'reason' => mb_substr($reason, 0, 255), 'idempotency_key' => $key, 'rate_n' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return 'done';
    }

    private function takePoints(int $userId, int $amount, int $balance, string $reason, int $adminId, string $key): string
    {
        $taken = DB::update('UPDATE users SET points = points - ?, updated_at = ? WHERE id = ? AND points >= ?', [$amount, now(), $userId, $amount]);
        if ($taken !== 1) {
            return 'short';
        }
        DB::table('f_wallet__points_logs')->insert([
            'user_id' => $userId, 'type' => 'admin_adjustment', 'amount' => -$amount, 'balance_before' => $balance,
            'actor_admin_id' => $adminId, 'reason' => mb_substr($reason, 0, 255), 'idempotency_key' => $key, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return 'done';
    }

    private function takeDollars(int $userId, string $amount, string $reason, int $adminId, string $key): string
    {
        $wallet = DB::table('users_wallets')->where('user_id', $userId)->lockForUpdate()->first(['id', 'balance', 'cut_amount', 'pending_amount']);
        // what can be taken is what is spendable: the balance, less what was paid out and what a pending withdrawal holds
        if ($wallet === null || bccomp(number_format((float) $wallet->balance - (float) $wallet->cut_amount - (float) $wallet->pending_amount, 2, '.', ''), $amount, 2) < 0) {
            return 'short';
        }
        WalletHelper::adjustPaid($userId, $amount, $reason);
        CoinLedger::recordDollarDeduction($userId, (int) bcmul($amount, '10000', 0), $reason, $adminId, $key);

        return 'done';
    }
}
