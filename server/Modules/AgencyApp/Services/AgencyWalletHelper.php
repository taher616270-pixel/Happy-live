<?php

namespace Modules\AgencyApp\Services;

use Modules\AgencyApp\Entities\AgencyWallet;
use Modules\AgencyApp\Entities\AgencyWalletLog;
use Modules\Wallet\Concerns\ManagesLedgerWallet;
use Illuminate\Support\Facades\DB;

/**
 * Money engine for a host agency's OWN dollar wallet (owner 2026-08-31): a
 * place distinct from the agency owner's personal users_wallets row, spent
 * through the exact same withdraw paths that already exist (shipping agency /
 * user / admin methods) directly from the agency wallet — never through the
 * owner's personal wallet.
 *
 * Same interface as Modules\Wallet\Helpers\WalletHelper, keyed on
 * agency_id instead of user_id, sharing the same locking / idempotency /
 * logging primitives via Modules\Wallet\Concerns\ManagesLedgerWallet — that trait is the
 * single source of the ledger algorithm; nothing here reimplements it.
 *
 * `agencies` is shared between host agencies (type=1) and shipping agencies
 * (type=2) via one column; every entry point here re-verifies type=1 before
 * touching agency_wallets, so a shipping agency can never get a dollar wallet.
 *
 * Placed in app/Services rather than Modules/UsersWallet/Helpers to match the
 * existing precedent for a new entity's own money engine: both
 * ShippingAgencyCoinsEngine and EntityWalletService (region/country)
 * live here, not inside the UsersWallet module.
 *
 * Wired in (2026-08-31): this is now the live money engine for every host
 * agency. Agency::getSalaryAttribute(), ChargeRepoService (chargeDollarForOwner
 * / chargeDollarForOwner_to_agency), PayEarningsAction, EarningsAction,
 * WalletHelper::addAllBalancesByDiffs, and the SalaryTransaction agent-request
 * flow (reserve/settle) all read and write through here — none of them touch
 * the owner's personal users_wallets row for agency money anymore. Existing
 * balances are moved out of the owner's wallet by
 * database/migrations/2026_08_31_210000_migrate_agency_wallet_balances_from_owner_wallets.php.
 */
class AgencyWalletHelper
{
    use ManagesLedgerWallet;

    /** agencies.type value for a host agency (see Modules\AgencyApp\Entities\Scopes\HostAgencyScope). */
    private const HOST_AGENCY_TYPE = 1;

    /**
     * Money in an agency wallet that can still be spent. Same bcmath
     * computation as wallet_available_by_wallet() (app/helper/helpers.php) —
     * that function is untyped and reads only balance/cut_amount/pending_amount,
     * so it already works unchanged on an AgencyWallet row.
     */
    public static function available(AgencyWallet $wallet): float
    {
        return wallet_available_by_wallet($wallet);
    }

    /**
     * What the agency's wallet can pay now, read WITHOUT a lock (balance - cut - held for withdrawals not yet decided, never below zero,
     * to the cent): the owner's card and the withdrawal screens show it, and a screen must not wait on a payment holding the row.
     * Every payment judges it again on the row it locks (reserve / adjustPaid / DollarPots::cut), never on this answer.
     */
    public static function availableUsd(int $agencyId): string
    {
        $wallet = DB::table('agency_wallets')->where('agency_id', $agencyId)->first(['balance', 'cut_amount', 'pending_amount']);

        return number_format(max(0.0, (float) wallet_available_by_wallet($wallet)), 2, '.', '');
    }

    /**
     * Unconditional credit to `balance`, idempotent on (operation_key, type).
     *
     * $sourceUserId is the host whose target achievement earned this
     * commission (owner 2026-08-31: "الوكيل يعرف كل دولار جه منين") — pass it
     * whenever the caller actually knows one host caused the credit
     * (WalletHelper::addAllBalancesByDiffs always does). Left null for
     * credits that are not tied to a single host.
     */
    public static function addBalance(int $agencyId, $amount, string $type, $relatedId = null, ?string $operationId = null, ?int $sourceUserId = null): void
    {
        self::assertHostAgency($agencyId);
        self::ledgerCredit(AgencyWallet::class, AgencyWalletLog::class, 'agency_id', $agencyId, $amount, $type, $relatedId, $operationId, ['source_user_id' => $sourceUserId]);
    }

    /**
     * Records money leaving the agency wallet. Positive = payout (checked
     * against available under lock); negative = a reversal, clamped so it can
     * never return more than was actually paid.
     */
    public static function adjustPaid(int $agencyId, $amount, string $note, $relatedId = null): void
    {
        self::assertHostAgency($agencyId);
        self::ledgerAdjustPaid(AgencyWallet::class, AgencyWalletLog::class, 'agency_id', $agencyId, $amount, $note, $relatedId);
    }

    /**
     * Holds money aside for a withdrawal request that still needs approval.
     */
    public static function reserve(int $agencyId, $amount, string $note, $relatedId = null): void
    {
        self::assertHostAgency($agencyId);
        self::ledgerReserve(AgencyWallet::class, AgencyWalletLog::class, 'agency_id', $agencyId, $amount, $note, $relatedId);
    }

    /**
     * Settles a held amount: approved => it leaves the wallet for good,
     * refused => the hold is dropped and the money is spendable again.
     */
    public static function settleReservation(int $agencyId, $amount, bool $approved, string $note, $relatedId = null): void
    {
        self::assertHostAgency($agencyId);
        self::ledgerSettleReservation(AgencyWallet::class, AgencyWalletLog::class, 'agency_id', $agencyId, $amount, $approved, $note, $relatedId);
    }

    /**
     * Is this a host agency that still exists: type=1 and not soft-deleted. The same question Agency::find() answered for
     * the callers that skip a commission silently (a shipping agency id, or a deleted agency, is not an error there).
     * Queried against the table, like assertHostAgency, so it does not depend on the Agency model.
     */
    public static function isLiveHostAgency(int $agencyId): bool
    {
        return DB::table('agencies')
            ->where('id', $agencyId)
            ->where('type', self::HOST_AGENCY_TYPE)
            ->whereNull('deleted_at')
            ->exists();
    }

    /**
     * Fail-closed: a dollar wallet exists only for a host agency (type=1) that is not deleted.
     * Queried directly against the table — not the Eloquent Agency model —
     * so this check never depends on that model's own global scope/observers.
     */
    private static function assertHostAgency(int $agencyId): void
    {
        $agency = DB::table('agencies')->where('id', $agencyId)->first(['type', 'deleted_at']);
        if ($agency === null || (int) $agency->type !== self::HOST_AGENCY_TYPE) {
            throw new \RuntimeException('Agency wallet is only available for a host agency (type=1).');
        }
        // a deleted agency's wallet was emptied as the app's profit: nothing more goes in or out (Youssef 11-13)
        if ($agency->deleted_at !== null) {
            throw new \RuntimeException('Agency wallet of a deleted agency takes no write.');
        }
    }
}
