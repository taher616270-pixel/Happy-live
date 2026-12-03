<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use App\Support\Account\AccountForfeiters;
use App\Support\Account\AccountForfeitRefused;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Services\Ledger\ForfeitCall;

/**
 * The settler of the charge agency (AccountForfeiters, subject `agency`): the coins a charge agency (agencies.type = 2) holds become the app's profit
 * when the agency is deleted. The owner's rule: what a deleted account held is recorded, nothing leaves without its line.
 *
 * The balance is agencies.coins (pending_coins is the part of it held for withdrawal requests: with a hold the panel's delete is refused, naming the amount, until the request is decided).
 * A user who owns a live charge agency is refused too (subject `user`): the agency is deleted or moved first. The row is locked, both columns are
 * zeroed, and the wallet records the coins (`wallet.record_forfeit`, required: with the wallet absent or switched off the delete is refused). The ledger
 * is written on the account of the agency itself (account_kind `agency`, account_ref = the agency id; the user argument of the call is ignored, so null is sent),
 * with the key ForfeitCall::key(<agency id>, feature, thing, null, 'agency'): an agency with coins and no owner is recorded the same way.
 *
 * Host agencies (type 1) share the table but are not this feature's: their gold is the agencies feature's settler.
 */
final class ChargeAgencyAccountSettler
{
    public const FEATURE = 'payment_gateways';

    /** the provider calls this when the port is resolved: $this->callAfterResolving(AccountForfeiters::class, [ChargeAgencyAccountSettler::class, 'register']) */
    public static function register(AccountForfeiters $forfeiters): void
    {
        $forfeiters->register(self::FEATURE, 'agency', fn (int $id, string $actor): array => self::settle($id, $actor));
        $forfeiters->register(self::FEATURE, 'user', fn (int $id, string $actor): array => self::refuseOwnerOfAgency($id));
    }

    /** a user who owns a live charge agency is not deleted: the agency would be left with no owner (owner decision 2026-11-13): delete or move the agency first */
    public static function refuseOwnerOfAgency(int $userId): array
    {
        if (DB::table('agencies')->where('app_owner_id', $userId)->where('type', 2)->whereNull('deleted_at')->exists()) {
            throw AccountForfeitRefused::blocked(__('paymentgateways::account.user_owns_charge_agency'));
        }

        return [];
    }

    /** @return list<array{kind:string,unit:string,amount:int}> */
    public static function settle(int $agencyId, string $actor = 'admin'): array
    {
        $row = DB::table('agencies')->where('id', $agencyId)->where('type', 2)->lockForUpdate()->first(['id', 'coins', 'pending_coins', 'app_owner_id']);
        if ($row === null || ((int) $row->coins <= 0 && (int) $row->pending_coins <= 0)) {
            return [];
        }
        $coins = (int) $row->coins;
        if ($actor === 'admin' && (int) $row->pending_coins > 0) {
            throw AccountForfeitRefused::blocked(__('paymentgateways::account.agency_has_pending_withdrawal', ['coins' => number_format((int) $row->pending_coins)]));
        }
        $run = app(AccountForfeiters::class)->current();
        if ($run === null || $run['subject'] !== 'agency' || $run['id'] !== $agencyId) {
            throw new \LogicException('the charge agency settler runs only inside the settling of that agency');
        }

        DB::table('agencies')->where('id', $agencyId)->update(['coins' => 0, 'pending_coins' => 0]);
        if ($coins === 0) {
            return [];
        }

        $thing = 'charge_agency_' . $agencyId . '_coins';
        FeatureCalls::require('wallet.record_forfeit', null, 'coins', $coins, 'account_deleted_' . $thing, ForfeitCall::key($agencyId, self::FEATURE, $thing, null, 'agency'));

        return [['kind' => $thing, 'unit' => 'coins', 'amount' => $coins]];
    }
}
