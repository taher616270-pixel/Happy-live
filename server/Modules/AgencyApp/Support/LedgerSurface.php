<?php

namespace Modules\AgencyApp\Support;

use Modules\AgencyApp\Entities\AgencyWallet;
use Modules\AgencyApp\Entities\AgencyWalletLog;
use Modules\Wallet\Entities\Charge;
use Modules\AgencyApp\Entities\Agency;

/**
 * The agency side of the rows the wallet engines write (the agency wallet, its log, the charges): the models used to name Agency
 * and Target themselves. The relations keep their names; a base without the feature has none of them.
 */
final class LedgerSurface
{
    public static function register(): void
    {
        AgencyWallet::resolveRelationUsing('agency', fn (AgencyWallet $w) => $w->belongsTo(Agency::class, 'agency_id'));

        AgencyWalletLog::resolveRelationUsing('agency', fn (AgencyWalletLog $l) => $l->belongsTo(Agency::class, 'agency_id'));
        // `related_id` has no companion type column; its meaning depends on (type, operation), mirroring Modules\Wallet\Entities\WalletLog:
        //   - agency_owner + add (target commission) -> Target id (level shown)
        //   - host_agency_charge                     -> counterpart User id
        //   - host_agency_charge_agency               -> counterpart Agency id
        AgencyWalletLog::resolveRelationUsing('target', fn (AgencyWalletLog $l) => app(\Modules\AgencyApp\Contracts\TargetLadder::class)->levelOf($l, 'related_id'));
        AgencyWalletLog::resolveRelationUsing('relatedAgency', fn (AgencyWalletLog $l) => $l->belongsTo(Agency::class, 'related_id'));

        Charge::resolveRelationUsing('senderAgency', fn (Charge $c) => $c->belongsTo(Agency::class, 'charger_id'));
    }
}
