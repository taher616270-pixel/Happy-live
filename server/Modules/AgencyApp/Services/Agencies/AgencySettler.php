<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services\Agencies;

use App\Support\Account\AccountForfeitRefused;
use App\Support\FeatureCalls;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\AgencyWalletHelper;

/**
 * What a deleted host agency gives up (the owner's rule 11-13: every balance of a deleted account is the app's profit, and recorded), registered with the base's
 * AccountForfeiters as the settler of 'agencies'/'agency' and run by AgencyDeletion once its members have moved. Inside the deletion's transaction:
 *  - refused (AccountForfeitRefused::blocked, the admin's words) while it still has members, while dollars are held for a withdrawal, or when the wallet
 *    does not answer wallet.record_forfeit;
 *  - else the dollars its wallet can still pay and the coins it holds are written first (wallet.record_forfeit through require, on the agency's own account:
 *    key forfeit:agency:<id>:1:agencies:<thing>, things agency_<id> in usd and agency_coins_<id> in coins), then the dollars cut from its wallet with their
 *    log line and the coins set to 0. No owner is needed: the line is the agency's, not a user's (the user of the call is null).
 * A second run on an emptied agency writes nothing.
 * A charge agency (agencies.type = 2) shares the table and is not this feature's: its coins are the payment gateways' settler's (ChargeAgencyAccountSettler,
 * same subject). Every other type is settled here, an odd value too (Youssef 11-26: `<> 2`, so nothing is left with no settler).
 */
final class AgencySettler
{
    public const FEATURE = 'agencies';

    /** agencies.type of a charge agency: the payment gateways' settler's, not this one's */
    public const CHARGE_AGENCY_TYPE = 2;

    /** what the database answers a NOWAIT lock it cannot grant: MySQL 8 (3572 ER_LOCK_NOWAIT), MariaDB (1205), as AgencyDeletion */
    private const LOCK_NOT_GRANTED = [3572, 1205];

    /** @return list<array{kind:string,unit:string,amount:string}> */
    public function __invoke(int $agencyId, string $actor): array
    {
        $agency = DB::table('agencies')->where('id', $agencyId)->lockForUpdate()->first(['id', 'type', 'coins', 'app_owner_id']);
        if ($agency === null || self::isChargeAgency($agency->type)) {
            return [];
        }
        // its people as they are now (a locking read: the caller's snapshot may be older than a member who joined meanwhile, and a settler run on its own
        // must not give up the balances of an agency that has members), WITHOUT waiting: inside the agency's deletion they are this transaction's own
        // locks already; run on its own, a person locked elsewhere (the deletion holding its people before the agency, a member's pass) is a change, and
        // waiting for it while the agency is held deadlocked with the deletion either way round (HostTransferCarryTest, Mariam's R3b)
        try {
            $people = DB::table('users')->where('agency_id', $agencyId)->lock('for update nowait')->get(['id', 'deleted_at']);
        } catch (QueryException $e) {
            if (! in_array((int) ($e->errorInfo[1] ?? 0), self::LOCK_NOT_GRANTED, true)) {
                throw $e;
            }
            throw AccountForfeitRefused::blocked(__('agencyapp::dashboard.delete_agency_members_changed'));
        }
        // the members who would move (AgencyMembersMove::count): live users of the agency, its owner excepted
        $owner = (int) ($agency->app_owner_id ?? 0);
        $members = $people->filter(fn ($person) => $person->deleted_at === null && (int) $person->id !== $owner)->count();
        if ($members > 0) {
            throw AccountForfeitRefused::blocked(__('agencyapp::dashboard.delete_agency_needs_a_target', ['count' => $members]));
        }
        $wallet = DB::table('agency_wallets')->where('agency_id', $agencyId)->lockForUpdate()->first(['balance', 'cut_amount', 'pending_amount']);
        if ($wallet !== null && bccomp((string) $wallet->pending_amount, '0', 2) > 0) {
            throw AccountForfeitRefused::blocked(__('agencyapp::dashboard.delete_agency_has_a_hold', ['usd' => bcadd((string) $wallet->pending_amount, '0', 2)]));
        }

        $usd = $wallet === null ? '0.00' : bcsub(bcsub((string) $wallet->balance, (string) $wallet->cut_amount, 2), (string) $wallet->pending_amount, 2);
        $usd = bccomp($usd, '0', 2) > 0 ? $usd : '0.00';
        $coins = bcadd((string) (int) $agency->coins, '0', 0);
        $coins = bccomp($coins, '0', 0) > 0 ? $coins : '0';
        if (bccomp($usd, '0', 2) > 0 && ! FeatureCalls::has('wallet.record_forfeit')) {
            throw AccountForfeitRefused::blocked(__('agencyapp::dashboard.delete_agency_no_forfeit', ['usd' => $usd]));
        }
        if (bccomp($coins, '0', 0) > 0 && ! FeatureCalls::has('wallet.record_forfeit')) {
            throw AccountForfeitRefused::blocked(__('agencyapp::dashboard.delete_agency_no_forfeit_coins', ['coins' => $coins]));
        }

        $done = [];
        if (bccomp($usd, '0', 2) > 0) {
            FeatureCalls::require('wallet.record_forfeit', null, 'usd', $usd, 'account_deleted_agency_' . $agencyId, self::key($agencyId, 'agency_' . $agencyId));
            AgencyWalletHelper::adjustPaid($agencyId, $usd, 'account_deleted', $agencyId);
            $done[] = ['kind' => 'agency_wallet', 'unit' => 'usd', 'amount' => $usd];
        }
        if (bccomp($coins, '0', 0) > 0) {
            FeatureCalls::require('wallet.record_forfeit', null, 'coins', (int) $coins, 'account_deleted_agency_coins_' . $agencyId, self::key($agencyId, 'agency_coins_' . $agencyId));
            DB::table('agencies')->where('id', $agencyId)->update(['coins' => 0]);
            $done[] = ['kind' => 'agency_coins', 'unit' => 'coins', 'amount' => $coins];
        }

        return $done;
    }

    /** the wallet's key of a give-up on the agency's own account: forfeit:agency:<id>:<round>:<feature>:<thing> (an agency has one round; a late credit names itself in <thing>) */
    public static function key(int $agencyId, string $thing): string
    {
        return 'forfeit:agency:' . $agencyId . ':1:' . self::FEATURE . ':' . $thing;
    }

    /**
     * the agency is gone (its row deleted, soft or hard): a late credit of it may be settled (AccountForfeiters::late). A charge agency is never this
     * feature's to settle late, gone or not; a row removed for good is gone whatever it was.
     */
    public static function gone(int $agencyId): bool
    {
        $row = DB::table('agencies')->where('id', $agencyId)->lockForUpdate()->first(['type', 'deleted_at']);
        if ($row === null) {
            return true;
        }

        return ! self::isChargeAgency($row->type) && $row->deleted_at !== null;
    }

    private static function isChargeAgency(mixed $type): bool
    {
        return $type !== null && (int) $type === self::CHARGE_AGENCY_TYPE;
    }
}
