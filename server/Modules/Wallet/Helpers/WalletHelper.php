<?php

namespace Modules\Wallet\Helpers;

use Exception;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Entities\UserWallet;
use Modules\Wallet\Entities\WalletLog;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\Wallet\Support\WithdrawMethods;
use Modules\Wallet\Support\WithdrawalSources;
use Modules\Wallet\Concerns\ManagesLedgerWallet;
use Modules\Wallet\Entities\UserWithdrawal;

class WalletHelper
{
    use ManagesLedgerWallet;

    /**
     *
     * @param int $userId
     * @param array $newData  ['user_target_earning'=>..,'agency_target_earning'=>..,'bd_commission'=>..]
     * @param array|null $oldData same keys
     *
     * the column names - 'sallary', 'agency_sallary', 'dB' - are accepted for the same values. They have to stay readable:
     * UpdateUserWalletBalances carries this array through the queue, so a job queued by a worker on older code holds them,
     * and a reader that did not know them would credit 0 and say nothing. Writers (the earnings observer) keep emitting
     * them until every queued payload is the new shape.
     * @param int|null $agencyId
     * @param string $type
     */
    public static function addAllBalancesByDiffs(int $userId, array $newData, ?array $oldData = null, ?int $agencyId = null, string $type = 'system' ,$target_id = null, ?string $operationId = null)
    {

        // Diffs come from decimal(20,4) salary columns: compute with bcmath at scale 4
        // to avoid binary-float drift before the value is credited to the wallet.
        $user_diff   = bcsub(sprintf('%.4f', $newData['user_target_earning'] ?? $newData['sallary'] ?? 0), sprintf('%.4f', $oldData['user_target_earning'] ?? $oldData['sallary'] ?? 0), 4);
        $agency_diff = bcsub(sprintf('%.4f', $newData['agency_target_earning'] ?? $newData['agency_sallary'] ?? 0), sprintf('%.4f', $oldData['agency_target_earning'] ?? $oldData['agency_sallary'] ?? 0), 4);
        $bd_diff     = bcsub(sprintf('%.4f', $newData['bd_commission'] ?? $newData['dB'] ?? 0), sprintf('%.4f', $oldData['bd_commission'] ?? $oldData['dB'] ?? 0), 4);

        if (!$userId) {
            throw new Exception(__('The user ID does not exist.'));
        }

        if (bccomp($user_diff, '0', 4) !== 0) {
            self::addBalance($userId, $user_diff, 'user' ,$target_id, $operationId);
        }

        // An agency's commission lands in the agency's OWN wallet (agency_wallets), never the owner's personal one.
        // A live host agency (type=1, not deleted) only. $userId (the host whose target this diff came from) is recorded
        // as source_user_id so the agency owner can see which host earned every dollar.
        if ($agencyId && bccomp($agency_diff, '0', 4) !== 0) {
            // the agencies feature answers (a server without it has no agency wallet to credit)
            \App\Support\FeatureCalls::call('agency.credit_commission', null, $agencyId, $agency_diff, 'agency_owner', $target_id, $operationId, $userId);
        }

        // A BD's earnings live in bd_monthly_earnings and are read and spent from the BD panel; the panel ledger
        // (BdAgencyHostEarningsService) is the single source of truth, so nothing is credited to the app account linked
        // through app_id.
    }


    private static function addBalance($userId, $amount, $type ,$target_id, ?string $operationId = null)
    {
        self::ledgerCredit(UserWallet::class, WalletLog::class, 'user_id', $userId, $amount, $type, $target_id, $operationId);
    }


    /**
     * Records money leaving the wallet — the ONE place a payout is written.
     *
     * The wallet is the single store of a person's earnings. The monthly rows in user_target_earnings /
     * agency_target_earnings are the record of what was EARNED in a month, not a second pot that can be spent on its own.
     *
     * A positive $amount is a payout, a negative one gives it back (a reversed
     * charge, an admin correction). Payouts are refused when the wallet cannot
     * cover them, checked under the same lock that writes.
     */
    public static function adjustPaid(int $userId, $amount, string $note, $relatedId = null): void
    {
        self::ledgerAdjustPaid(UserWallet::class, WalletLog::class, 'user_id', $userId, $amount, $note, $relatedId);
    }

    /**
     * Holds money aside for a withdrawal request that still needs approval.
     * The amount stays in `balance` but is no longer available to spend, so a
     * second request cannot be raised against it.
     */
    public static function reserve(int $userId, $amount, string $note, $relatedId = null): void
    {
        self::ledgerReserve(UserWallet::class, WalletLog::class, 'user_id', $userId, $amount, $note, $relatedId);
    }

    /**
     * Settles a held amount: approved => it leaves the wallet for good,
     * refused => the hold is simply dropped and the money is spendable again.
     */
    public static function settleReservation(int $userId, $amount, bool $approved, string $note, $relatedId = null): void
    {
        self::ledgerSettleReservation(UserWallet::class, WalletLog::class, 'user_id', $userId, $amount, $approved, $note, $relatedId);
    }

    /**
     * Creates a pending withdrawal against an admin-defined withdraw method.
     *
     * Server-side trust boundary: the method, the minimum, and every required
     * field are re-validated here from the DB — nothing from the client is
     * trusted. $fields is the client-submitted map of withdraw_field_id => value
     * for the chosen method's fields.
     *
     * B3 (kept): the balance check and pending debit run inside DB::transaction
     * with the wallet row held under lockForUpdate, so availability is re-read
     * atomically and concurrent withdrawals can't oversubscribe the wallet.
     *
     * $agencyId: when set, the
     * hold is placed on THAT agency's own agency_wallets row via
     * AgencyWalletHelper::reserve — the personal users_wallets row identified
     * by $userId is never read or touched. $agencyId is always a value the
     * caller resolved server-side from the requester's own token
     * (UsersWalletController::requestWithdrawal); it is never client input.
     * $userId still names who asked (for the admin card + notification).
     *
     * $bdId: when set,
     * the request belongs to a BD and the hold is placed on his bd_monthly_earnings
     * rows via the 'bd' WithdrawalSource. A BD is an `admin_users` row, so the
     * request carries user_id = NULL and is identified by bd_id alone — his
     * optional admin_users.app_id link is explicitly not a money identity (see
     * addAllBalancesByDiffs above). Like $agencyId, it is always resolved
     * server-side from the authenticated BD, never taken from client input.
     */
    public static function createWithdrawal($userId, $amount, $paymentWithdrawTypeId, array $fields = [], ?int $agencyId = null, ?int $bdId = null)
    {
        $type = WithdrawMethods::find((int) $paymentWithdrawTypeId);
        if (!$type) {
            throw new Exception('Withdraw method not found.');
        }

        if ($amount < (float) $type['min_value']) {
            throw new Exception('Amount is below the minimum for this withdraw method.');
        }

        // Validate submitted values against THIS method's defined fields only.
        // Every defined field is required; unknown field ids are rejected.
        $definedFieldIds = array_column($type['fields'], 'id');
        $storedFields = [];
        foreach ($type['fields'] as $field) {
            $value = $fields[$field['id']] ?? null;
            if ($value === null || $value === '' || (is_string($value) && trim($value) === '')) {
                throw new Exception('Missing required field: ' . ($field['name'] ?? $field['id']));
            }
            if ($field['type'] === 'int' && !is_numeric($value)) {
                throw new Exception('Field must be numeric: ' . ($field['name'] ?? $field['id']));
            }
            $storedFields[] = [
                'field_id' => $field['id'],
                'name'     => $field['name'],
                'name_en'  => $field['name_en'],
                'type'     => $field['type'],
                'value'    => $field['type'] === 'int' ? (string) $value : trim((string) $value),
            ];
        }
        foreach (array_keys($fields) as $submittedId) {
            if (!in_array((int) $submittedId, $definedFieldIds, true)) {
                throw new Exception('Unknown field for this withdraw method.');
            }
        }

        $meta = [
            'payment_withdraw_type_id' => $type['id'],
            'method_name'              => $type['name'],
            'method_name_en'           => $type['name_en'],
            'fields'                   => $storedFields,
        ];

        if ($bdId !== null) {
            $source = WithdrawalSources::require('bd');

            return DB::transaction(function () use ($source, $bdId, $amount, $type, $meta) {
                $userWithdrawal = UserWithdrawal::create([
                    'user_id'                  => null,
                    'bd_id'                    => $bdId,
                    'amount'                   => $amount,
                    'payment_withdraw_type_id' => $type['id'],
                    'status'                   => 'pending',
                    'meta'                     => $meta,
                ]);

                // Throws NotInfMoneyException on insufficient available, which
                // rolls back the insert above too — no orphaned pending row.
                $source->reserve($bdId, $amount, $userWithdrawal->id);

                return $userWithdrawal;
            });
        }

        if ($agencyId !== null) {
            $source = WithdrawalSources::require('agency');

            return DB::transaction(function () use ($source, $userId, $agencyId, $amount, $type, $meta) {
                $userWithdrawal = UserWithdrawal::create([
                    'user_id'                  => $userId,
                    'agency_id'                => $agencyId,
                    'amount'                   => $amount,
                    'payment_withdraw_type_id' => $type['id'],
                    'status'                   => 'pending',
                    'meta'                     => $meta,
                ]);

                // Throws NotInfMoneyException on insufficient available, which
                // rolls back the insert above too — no orphaned pending row.
                $source->reserve($agencyId, $amount, $userWithdrawal->id);

                return $userWithdrawal;
            });
        }

        UserWallet::firstOrCreate(['user_id' => $userId]);

        return DB::transaction(function () use ($userId, $amount, $type, $meta) {
            $wallet = UserWallet::where('user_id', $userId)->lockForUpdate()->first();

            $available = wallet_available_by_wallet($wallet);

            if ($available < $amount) {
                throw new NotInfMoneyException('Insufficient balance.');
            }

            $wallet->increment('pending_amount', $amount);
            $wallet->refresh();

            $userWithdrawal = UserWithdrawal::create([
                'user_id'                  => $userId,
                'amount'                   => $amount,
                'payment_withdraw_type_id' => $type['id'],
                'status'                   => 'pending',
                'meta'                     => $meta,
            ]);

            // Same rule as ManagesLedgerWallet::ledgerReserve: the hold puts the
            // money out of reach right now, so available falls by $amount and the
            // row says -$amount, with before/after read off the available money, not off `balance` (the hold never touches it).
            WalletLog::create([
                'wallet_id' => $wallet->id,
                'user_id' => $userId,
                'amount' => -$amount,
                'operation' => 'withdrawal_pending',
                'type' => 'user',
                'before_amount' => $available,
                'after_amount' => wallet_available_by_wallet($wallet),
                'related_id' => $userWithdrawal->id,
            ]);

            return $userWithdrawal;
        });
    }
    

}
