<?php

namespace Modules\PaymentGateways\Services;

use Modules\PaymentGateways\Contracts\ShippingAgencyWallet;
use Modules\Wallet\Enum\UserTypeEnum;
use Modules\Wallet\Entities\Charge;
use Modules\PaymentGateways\Entities\ShippingAdminTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * The single money engine for the charge agencies' coins: every write to `agencies.coins` lives here, so there is exactly one place
 * to audit. The chain is admin -> (region ->) country -> charge agency -> user, and this engine owns the agency end of it:
 *
 *   - sellToAgency: a COUNTRY sells coins to a charge agency (countries.coins -> agencies.coins), one locked, idempotent movement;
 *   - ownerAdjustAgency / panelChargeAgency: the admin (the source of every coin) tops an agency up or claws it back, which is the
 *     whole path when no region/country feature is installed;
 *   - adjustAgencyCoinsInTransaction / creditShippingAgencyCoinsInTransaction: the single-step writes of other flows inside their own
 *     transaction (a withdrawal accepted, a purchase claimed, an agency selling to a user).
 *
 * The sale keeps the protections of the country funding it replaces (owner 2026-11-05: the extra position between country and agency
 * was cancelled):
 *
 *   - Atomic: debit, credit and both ledger legs commit together inside one DB::transaction, or nothing does.
 *   - Locked: the country row is held under lockForUpdate BEFORE it is read, then the seller account (its wallet freeze flag), then
 *     the agency row (fixed order: countries -> admin_users -> agencies), so concurrent moves serialize without deadlocking.
 *   - Non-negative: the sufficiency check runs INSIDE the lock, so a race cannot oversubscribe a balance.
 *   - Idempotent: the caller supplies operation_key; the presence of the OUT leg for that key and seller short-circuits the whole move
 *     to a no-op. The unique (operation_key, type, sender_id) index is the DB-level backstop.
 *   - Bounded: credits are rejected if they would push the receiver past self::MAX_COINS (BIGINT headroom).
 *   - Whole coins: balances are integer columns, so the amount is an integer (there is no decimal to round, hence no bcmath here).
 *
 * Trust boundary: the seller is always the authenticated country account resolved by the caller (never read from the request), and
 * the agency's scope (same country, a verified charge agency) is enforced by the caller before delegating here.
 */
class ShippingAgencyCoinsEngine
{
    /**
     * Signed BIGINT ceiling with headroom. agencies.coins is unsigned BIGINT and countries.coins is BIGINT; this bound is safe for both.
     */
    public const MAX_COINS = 9000000000000000000;

    /**
     * One OWNER top-up (or deduction) of an agency wallet moves at most this many coins (#1045 P2-5, owner decision 10-09; 9e15 since 2026-11-16, an admin charges
     * any number): above AdminChargeConfirm::CONFIRM_ABOVE the press carries the amount typed again (confirm_amount, checked by the panel action).
     */
    public const OWNER_TOP_UP_MAX_COINS = \Modules\Wallet\Services\Ledger\AdminBalanceAdjustment::ABSOLUTE_MAX_COINS;

    /**
     * Country -> charge agency. Debits the COUNTRY ENTITY wallet (countries.coins: the money belongs to the country, not to the
     * manager account) and credits the agency's coin balance (agencies.coins), with two ledger legs in shipping_admin_transactions.
     *
     * @param  object  $seller  a country account row: id, type and country_id are all it reads
     * @throws \RuntimeException on validation / insufficient-balance / overflow / freeze / a missing or foreign agency.
     * @return bool true on apply, false when the operation was already applied.
     */
    public function sellToAgency(
        object $seller,
        ShippingAgencyWallet $agency,
        int $coins,
        string $operationKey
    ): bool {
        $this->assertPositive($coins);

        // a row of another type (a bd with a country_id) must never spend a country's wallet
        if (($seller->type ?? null) !== 'country') {
            throw new \RuntimeException(__('Country not found for this manager'));
        }

        $countryId = (int) $seller->country_id;
        if (!$countryId) {
            throw new \RuntimeException(__('Country not found for this manager'));
        }

        return $this->applyIdempotent(fn () => DB::transaction(function () use ($seller, $agency, $coins, $operationKey, $countryId) {
            // Idempotency short-circuit (in-transaction, so it is consistent with the row locks below).
            if ($this->alreadyApplied($operationKey, ShippingAdminTransaction::SALE_OUT, (int) $seller->id)) {
                return false;
            }

            // Country-entity global freeze gate (owner 2026-08-19): this is a COUNTRY outbound spend (countries.coins is the debited
            // wallet), so it honors the country entity kill-switch, fail-closed and inside the transaction.
            if (! \Modules\Wallet\Support\EntityLedger::available() || \Modules\Wallet\Support\EntityLedger::stopped('country')) {
                throw new \RuntimeException(__('paymentgateways::api_responses.freez_charge'));
            }

            // Cross-table lock in the fixed global order countries -> admin_users -> agencies (EntityWalletService locks
            // regions -> countries; nothing locks agencies or admin_users before countries, so no cycle). Balances are read from the
            // very same locked reads.
            $senderBefore = (int) DB::table('countries')
                ->where('id', $countryId)
                ->lockForUpdate()
                ->value('coins');

            // The seller's wallet freeze (#479 / #502): the account's own is_frozen_wallet flag, read from the table under a row lock
            // taken right after the country row, so a freeze committed before this move is seen here and one that comes after waits.
            if (\Modules\Wallet\Support\EntityLedger::actorWalletFrozen((int) $seller->id, lock: true)) {
                throw new \Modules\PaymentGateways\Exceptions\ShippingWalletFrozenException(__('your wallet frozen.'));
            }

            // the agency row is locked on the same read that proves it is a live shipping agency of THIS country
            $row = DB::table('agencies')
                ->where('id', $agency->walletId())
                ->where('type', 2)
                ->where('country_id', $countryId)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first(['coins', 'is_frozen']);
            if ($row === null) {
                throw new \Modules\PaymentGateways\Exceptions\CoinsRowNotFoundException(__('This agency not found'));
            }
            // the controller checks the freeze before the lock; a freeze committed since then is seen here, on the locked read
            if ((int) $row->is_frozen === 1) {
                throw new \RuntimeException(__('it_agency_freez_charge'));
            }
            $agencyBefore = (int) $row->coins;

            if ($senderBefore < $coins) {
                throw new \RuntimeException(__('balance not enough'));
            }
            self::assertNoOverflow($agencyBefore, $coins);

            DB::table('countries')->where('id', $countryId)->decrement('coins', $coins);
            DB::table('agencies')->where('id', $agency->walletId())->increment('coins', $coins);

            // the coin ledger sees the move too (two legs of one transaction that sum to zero: the country out, the agency in), inside this transaction and
            // after the two locks; in strict mode a failure rolls the whole sale back. Same call the region -> country movement makes.
            \Modules\Wallet\Services\Ledger\CoinLedger::recordEntity(
                'country:' . $countryId, -$coins, 'transfer', 'agency:' . (int) $agency->walletId(), $senderBefore - $coins, 'country_sale', null, null, (int) $seller->id
            );

            $this->writeLeg($operationKey, ShippingAdminTransaction::SALE_OUT, 'sale', 'country_manager', (int) $seller->id, 'shipping_agency', $agency->walletId(), $coins, $senderBefore, $senderBefore - $coins, $countryId, (int) $seller->id);
            $this->writeLeg($operationKey, ShippingAdminTransaction::SALE_IN, 'sale', 'country_manager', (int) $seller->id, 'shipping_agency', $agency->walletId(), $coins, $agencyBefore, $agencyBefore + $coins, $countryId, (int) $seller->id);

            return true;
        }));
    }

    /* ─────────────────────────── owner top-up ─────────────────────────── */

    /**
     * Owner (dash) tops up / claws back a shipping agency wallet directly.
     * $coins is signed: positive credits, negative debits (never below zero,
     * checked under lock).
     *
     * The owner is the source of every coin in the system, so this move
     * deliberately bypasses the chain the sale enforces (country -> agency):
     * it is the same owner authority that tops up a region/country entity
     * wallet (EntityWalletService::adminAdjust), and it mirrors that method's
     * shape exactly. It is also the whole path on a server with no
     * region/country feature: admin -> agency. Do not "fix" it back into the
     * chain — the chain guard exists to stop a COUNTRY ACCOUNT selling outside
     * its own country, not the owner.
     *
     * Deliberately NOT gated on the country stop switch or agencies.is_frozen:
     * a freeze stops the frozen party's own spending, never the owner's
     * control over it — the same semantics documented on EntityWalletService's
     * stop switches.
     *
     * @return Charge the ledger row (balance_before = agency balance pre-move).
     * @throws \RuntimeException on validation / insufficient balance / overflow.
     */
    public function ownerAdjustAgency(ShippingAgencyWallet $agency, int $coins, int $adminId, ?string $reason = null, mixed $confirmAmount = null): Charge
    {
        // Above OWNER_TOP_UP_MAX_COINS only with the amount typed again (W10); the confirmation is the unsigned amount of the press.
        if ($coins === 0 || ! \Modules\PaymentGateways\Support\AdminChargeConfirm::confirmed(abs($coins), $confirmAmount)) {
            throw new \RuntimeException(__('This value is not allowed'));
        }

        return DB::transaction(function () use ($agency, $coins, $adminId, $reason) {
            $before = $this->moveAgencyCoins((int) $agency->walletId(), $coins);

            // Same ledger shape as the region/country owner top-up. The
            // ENTITY_LEDGER marker matters beyond bookkeeping: the region and
            // country charge reports pull legacy rows by bare `user_id` with no
            // user_type filter, so an agency row written with a legacy
            // amount_type would surface in the report of whichever manager
            // happens to share that id. The marker keeps it out of both.
            $charge = new Charge();
            $charge->charger_id = $adminId;
            $charge->charger_type = 'dash';
            $charge->user_id = $agency->walletId();
            $charge->agency_id = null;
            $charge->user_type = UserTypeEnum::AGENCY;
            $charge->amount = $coins;
            $charge->amount_type = \Modules\Wallet\Entities\Charge::ENTITY_LEDGER;
            $charge->usd = 0; // owner top-ups are coin-only, like the entity layer
            $charge->balance_before = $before;
            // the reason lives on the ledger row itself (it is mandatory in the panel action), not only on the invoice written after
            $charge->admin_note = $reason;
            $charge->save();

            return $charge;
        });
    }

    /**
     * The panel's USD charge of an agency (ChargeAction2): the same locked, bounded, non-negative move as
     * ownerAdjustAgency, but the ledger row keeps the legacy shape the agency charge reports read (the USD
     * amount, agency_id set, no entity-ledger marker) and the caller's invoice row is written in the same
     * transaction, so a charge either has its row and its invoice or neither.
     *
     * @param  string  $usd  signed decimal string, e.g. '5.00' or '-0.50' (the sign of $coins)
     * @param  \Closure(Charge):void  $recordInvoice  runs inside the transaction, after the ledger row exists
     * @param  array{ip?:?string, agent?:?string, name?:?string, note?:?string}  $audit  who pressed it, from where: kept on the charges row with the balance after
     *         the move (the audit is the engine's, written in the same transaction, not a field of the form)
     * @throws \RuntimeException on a zero/oversized move (one move is at most OWNER_TOP_UP_MAX_COINS, whoever calls), a missing agency, insufficient balance or overflow
     */
    public function panelChargeAgency(ShippingAgencyWallet $agency, int $coins, string $usd, int $adminId, \Closure $recordInvoice, array $audit = []): Charge
    {
        // with the regions installed the coins come down the chain: a direct charge of an agency is refused for every caller

        if ($coins === 0 || abs($coins) > self::OWNER_TOP_UP_MAX_COINS) {
            throw new \RuntimeException(__('This value is not allowed'));
        }

        return DB::transaction(function () use ($agency, $coins, $usd, $adminId, $recordInvoice, $audit) {
            $before = $this->moveAgencyCoins((int) $agency->walletId(), $coins, __('Insufficient agency balance'));

            $charge = new Charge();
            $charge->charger_id = $adminId;
            $charge->charger_type = 'dash';
            $charge->user_id = $agency->walletId();
            $charge->agency_id = $agency->walletId();
            $charge->user_type = 'agency';
            $charge->amount = $coins;
            $charge->usd = $usd;
            $charge->balance_before = $before;
            $charge->balance_after = $before + $coins;
            $charge->actor_ip = isset($audit['ip']) ? mb_substr((string) $audit['ip'], 0, 45) : null;
            $charge->actor_agent = isset($audit['agent']) ? mb_substr((string) $audit['agent'], 0, 255) : null;
            $charge->actor_name = isset($audit['name']) ? mb_substr((string) $audit['name'], 0, 191) : null;
            $charge->admin_note = isset($audit['note']) && $audit['note'] !== '' ? mb_substr((string) $audit['note'], 0, 255) : null;
            $charge->save();

            $recordInvoice($charge);

            return $charge;
        });
    }

    /**
     * For a caller that already owns a transaction and writes an agency's coins as ONE step of it (a withdrawal
     * request accepted, a BD selling commission): the same locked, bounded, non-negative move, no ledger row (the
     * caller writes its own). Never `$agency->coins += n; $agency->save()` on a model loaded earlier: that declares the
     * balance and erases whatever committed in between.
     *
     * @return int the agency's balance before the move
     * @throws \LogicException outside a transaction (the lock would be released at once)
     * @throws \RuntimeException on a missing agency, insufficient balance or overflow
     */
    public function adjustAgencyCoinsInTransaction(int $agencyId, int $coins): int
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('adjustAgencyCoinsInTransaction must run inside a transaction');
        }
        if (abs($coins) > self::MAX_COINS) {
            throw new \RuntimeException(__('This value is not allowed'));
        }

        // the locked read itself must find a LIVE shipping agency, as the purchase credit does: a host agency or a deleted one behind the id is "not found"
        return $this->moveAgencyCoins($agencyId, $coins, null, ['type' => 2, 'deleted_at' => null]);
    }

    /**
     * The same locked, bounded step for the one flow whose agency is a HOST agency (type 1): a withdrawal request accepted in coins. The request
     * belongs to a host agency (AgentEarningWithdrawalRequest::agency() is type 1 only), so adjustAgencyCoinsInTransaction (shipping agencies only,
     * since 1.8.3) refused every such acceptance. Here the locked read must find a LIVE host agency; a shipping agency or a deleted one behind the id
     * is "not found" and nothing is written.
     *
     * @return int the agency's balance before the move
     * @throws \LogicException outside a transaction
     * @throws \RuntimeException on a missing agency, insufficient balance or overflow
     */
    public function adjustHostAgencyCoinsInTransaction(int $agencyId, int $coins): int
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('adjustHostAgencyCoinsInTransaction must run inside a transaction');
        }
        if (abs($coins) > self::MAX_COINS) {
            throw new \RuntimeException(__('This value is not allowed'));
        }

        return $this->moveAgencyCoins($agencyId, $coins, null, ['type' => 1, 'deleted_at' => null]);
    }

    /**
     * The ONE credit of a shipping agency's coins for a PURCHASE (a claimed coin_logs row): the single writer behind the coin_logs claim
     * (CoinHelper::applyCoinLog -> the agencies feature's CoinLogOwners closure), so the payment redirect and the gateway callbacks no longer
     * increment agencies.coins on their own (#1293, adversarial conditions of adam).
     *
     *  - credit only: $coins must be a whole number > 0 and <= MAX_COINS, otherwise a RuntimeException (a zero, a negative or a huge value
     *    is refused, never ignored); the overflow check runs on the LOCKED balance.
     *  - the row must be a LIVE shipping agency (type = 2, not soft-deleted) on the very locked read: a host agency behind the same id, or a
     *    deleted agency, is "not found" (CoinsRowNotFoundException) and nothing is written.
     *  - runs INSIDE the caller's transaction, whose first lock is the coin_logs row (coin_logs, then agencies; never users): outside one it
     *    throws LogicException. It cannot know a replay: the caller locks the log, re-reads its status, credits, and flips status in the same
     *    transaction (CoinHelper::applyCoinLog).
     *
     * @return int the agency's balance before the credit
     */
    public function creditShippingAgencyCoinsInTransaction(int $agencyId, int $coins): int
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('creditShippingAgencyCoinsInTransaction must run inside a transaction');
        }
        $this->assertPositive($coins);

        return self::moveCoinsLocked(
            'agencies',
            $agencyId,
            $coins,
            __('This agency not found'),
            __('balance not enough'),
            ['type' => 2, 'deleted_at' => null],
        );
    }

    /**
     * What a LIVE shipping agency can still ask to take out: its coins minus the coins held for requests that are not decided yet. Not a lock:
     * a figure to show; the hold below counts again under the row lock. 0 for a missing, host or deleted agency.
     */
    public function withdrawableCoins(int $agencyId): int
    {
        $row = DB::table('agencies')->where('id', $agencyId)->where('type', 2)->whereNull('deleted_at')->first(['coins', 'pending_coins']);

        return $row === null ? 0 : max(0, (int) $row->coins - (int) $row->pending_coins);
    }

    /**
     * A withdrawal request HOLDS $coins of a live shipping agency (agencies.pending_coins up; agencies.coins is not touched yet). The row is
     * locked BEFORE it is read, and what is available (coins - pending_coins) is counted on that locked read, so two requests at the same
     * instant can never hold more than the agency has. A frozen agency does not spend its own coins (the same rule as a sale from its wallet).
     *
     * @throws \LogicException outside a transaction
     * @throws \Modules\PaymentGateways\Exceptions\CoinsRowNotFoundException  no live shipping agency behind the id
     * @throws \Modules\PaymentGateways\Exceptions\ShippingAgencyFrozenException
     * @throws \Modules\Wallet\Exceptions\NotInfMoneyException  the available coins do not cover it
     */
    public function holdForWithdrawalInTransaction(int $agencyId, int $coins): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('holdForWithdrawalInTransaction must run inside a transaction');
        }
        $this->assertPositive($coins);

        $row = DB::table('agencies')->where('id', $agencyId)->where('type', 2)->whereNull('deleted_at')->lockForUpdate()->first(['coins', 'pending_coins', 'is_frozen']);
        if ($row === null) {
            throw new \Modules\PaymentGateways\Exceptions\CoinsRowNotFoundException(__('This agency not found'));
        }
        if ((int) $row->is_frozen === 1) {
            throw new \Modules\PaymentGateways\Exceptions\ShippingAgencyFrozenException(__('it_agency_freez_charge'));
        }
        if ((int) $row->coins - (int) $row->pending_coins < $coins) {
            throw new \Modules\Wallet\Exceptions\NotInfMoneyException(__('balance not enough'));
        }

        DB::table('agencies')->where('id', $agencyId)->increment('pending_coins', $coins);
    }

    /**
     * The hold is given back (the request was refused): agencies.pending_coins down by $coins, agencies.coins untouched. Locked like the hold.
     * A refusal always succeeds: a frozen agency, a deleted one, or a hold that is already smaller than $coins (it only goes down to 0) are all
     * released; and when no shipping agency is behind the id any more (deleted for good, or turned into another type) there is nothing to give
     * back and no balance is touched.
     *
     * @return bool whether a shipping agency row was found and its hold lowered
     */
    public function releaseWithdrawalHoldInTransaction(int $agencyId, int $coins): bool
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('a withdrawal verdict must run inside a transaction');
        }
        $this->assertPositive($coins);

        $found = DB::table('agencies')->where('id', $agencyId)->where('type', 2)->lockForUpdate()->exists();
        if (! $found) {
            return false;
        }

        DB::table('agencies')->where('id', $agencyId)->update(['pending_coins' => DB::raw('IF(pending_coins > ' . $coins . ', pending_coins - ' . $coins . ', 0)')]);

        return true;
    }

    /**
     * The request was approved: the held coins leave the agency for good (agencies.coins and agencies.pending_coins both down by $coins, in one
     * locked step). Never negative: the coins must still be there and still be held. Not blocked by a freeze: the admin's verdict is the
     * owner's control, not the agency's own spending. A deleted (soft) agency still has its hold to settle: only the type is demanded.
     *
     * @throws \Modules\PaymentGateways\Exceptions\CoinsRowNotFoundException  no shipping agency behind the id any more
     * @throws \Modules\PaymentGateways\Exceptions\ShippingAgencyHoldShortException  fewer coins are held (or present) than are taken
     */
    public function takeWithdrawalHoldInTransaction(int $agencyId, int $coins): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('a withdrawal verdict must run inside a transaction');
        }
        $this->assertPositive($coins);

        $row = DB::table('agencies')->where('id', $agencyId)->where('type', 2)->lockForUpdate()->first(['coins', 'pending_coins']);
        if ($row === null) {
            throw new \Modules\PaymentGateways\Exceptions\CoinsRowNotFoundException(__('This agency not found'));
        }
        if ((int) $row->pending_coins < $coins || (int) $row->coins < $coins) {
            throw new \Modules\PaymentGateways\Exceptions\ShippingAgencyHoldShortException(__('balance not enough'));
        }

        DB::table('agencies')->where('id', $agencyId)->update([
            'pending_coins' => DB::raw('pending_coins - ' . $coins),
            'coins' => DB::raw('coins - ' . $coins),
        ]);
    }

    /**
     * The one statement path that changes agencies.coins for a panel move: the row is locked BEFORE it is read
     * (single-table lock: no cycle with the countries -> admin_users -> agencies order of the sale), the
     * sufficiency and overflow checks run on that locked read, and the change is an increment/decrement, never a
     * declared balance. Must run inside a transaction. Returns the balance before the move.
     */
    private function moveAgencyCoins(int $agencyId, int $coins, ?string $insufficientMessage = null, array $mustMatch = []): int
    {
        return self::moveCoinsLocked(
            'agencies',
            $agencyId,
            $coins,
            __('This agency not found'),
            $insufficientMessage ?? __('balance not enough'),
            $mustMatch,
        );
    }

    /**
     * The one lock + bound + change for a single-table coins column (agencies, regions, countries): lock the row
     * BEFORE reading it, refuse a debit past the locked balance and a credit past MAX_COINS on that same read, then
     * increment/decrement. Must run inside a transaction. Returns the balance before the move. $table is a fixed
     * name from the callers, never user input.
     */
    public static function moveCoinsLocked(string $table, int $id, int $coins, string $notFoundMessage, string $insufficientMessage, array $mustMatch = []): int
    {
        if (! in_array($table, ['agencies', 'regions', 'countries'], true)) {
            throw new \InvalidArgumentException("moveCoinsLocked: unsupported table {$table}");
        }
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('moveCoinsLocked must run inside a transaction: the row lock is released at once outside one.');
        }

        // $mustMatch (column => value, null = IS NULL) narrows the LOCKED read itself (never a second read): a row of another kind, e.g.
        // a host agency behind a shipping agency's id, is "not found" and is never touched. Column names are fixed by the callers.
        // an agency's coins held for withdrawal requests that are not decided yet (agencies.pending_coins) are not spendable by any other move:
        // the sufficiency check below counts coins - held on this same locked read (a server that has not run the column's migration yet holds nothing)
        $holds = $table === 'agencies' && self::hasPendingCoinsColumn();
        $row = DB::table($table)->where('id', $id)->where($mustMatch)->lockForUpdate()->first($holds ? ['coins', 'pending_coins'] : ['coins']);
        if ($row === null) {
            throw new \Modules\PaymentGateways\Exceptions\CoinsRowNotFoundException($notFoundMessage);
        }
        $before = (int) $row->coins;
        $held = $holds ? (int) $row->pending_coins : 0;

        if ($coins < 0 && $before - $held < -$coins) {
            throw new \RuntimeException($insufficientMessage);
        }
        if ($coins > 0) {
            self::assertNoOverflow($before, $coins);
        }

        if ($coins >= 0) {
            DB::table($table)->where('id', $id)->increment('coins', $coins);
        } else {
            DB::table($table)->where('id', $id)->decrement('coins', -$coins);
        }

        return $before;
    }

    /**
     * Runs a wallet move and converts a unique-index collision on
     * (operation_key, type, sender_id) into the same graceful "already processed" no-op
     * that alreadyApplied() returns. This closes the window where two concurrent
     * requests carrying the same operation_key both pass the in-transaction
     * existence check and then race on the INSERT: the loser's transaction is
     * rolled back by DB::transaction before this catch runs, so no partial state
     * survives. The catch is narrowed to duplicate-entry (MySQL error 1062); any
     * other QueryException still propagates.
     *
     * @param  \Closure():bool  $move
     */
    private function applyIdempotent(\Closure $move): bool
    {
        try {
            return $move();
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return false;
            }
            throw $e;
        }
    }

    private function assertPositive(int $coins): void
    {
        if ($coins <= 0) {
            throw new \RuntimeException(__('This value is not allowed'));
        }
        if ($coins > self::MAX_COINS) {
            throw new \RuntimeException(__('This value is not allowed'));
        }
    }

    /** set once the column was seen: a column that exists stays (the migration never drops it) */
    private static bool $pendingCoinsColumnSeen = false;

    /**
     * whether agencies.pending_coins exists on this server (the column comes with the feature's migration). Only "yes" is remembered for the life of
     * the process; "no" is asked again every time, so a long-running worker (queue, Octane) that booted before the migration starts holding coins as
     * soon as the column is there, without a restart.
     */
    private static function hasPendingCoinsColumn(): bool
    {
        if (self::$pendingCoinsColumnSeen) {
            return true;
        }

        return self::$pendingCoinsColumnSeen = \Illuminate\Support\Facades\Schema::hasColumn('agencies', 'pending_coins');
    }

    public static function assertNoOverflow(int $before, int $coins): void
    {
        if ($before > self::MAX_COINS - $coins) {
            throw new \RuntimeException(__('This value is not allowed'));
        }
    }

    /** the key belongs to the actor that debits: another actor sending the same key is a different operation */
    private function alreadyApplied(string $operationKey, string $outType, int $senderId): bool
    {
        return ShippingAdminTransaction::where('operation_key', $operationKey)
            ->where('type', $outType)
            ->where('sender_id', $senderId)
            ->exists();
    }

    private function writeLeg(
        string $operationKey,
        string $type,
        string $operation,
        string $senderType,
        int $senderId,
        string $receiverType,
        int $receiverId,
        int $coins,
        int $before,
        int $after,
        $countryId,
        int $createdBy
    ): void {
        ShippingAdminTransaction::create([
            'operation_key' => $operationKey,
            'type'           => $type,
            'operation'      => $operation,
            'sender_type'    => $senderType,
            'sender_id'      => $senderId,
            'receiver_type'  => $receiverType,
            'receiver_id'    => $receiverId,
            'coins'          => $coins,
            'before_amount'  => $before,
            'after_amount'   => $after,
            'country_id'     => $countryId,
            'created_by'     => $createdBy,
        ]);
    }
}
