<?php

namespace Modules\AgencyApp\Entities;

use Modules\AgencyApp\Entities\AgencyWalletLog;

use Illuminate\Database\Eloquent\Model;

/**
 * A host agency's own dollar wallet — separate from its owner's personal
 * users_wallets row (owner 2026-08-31: "مكان وده مكان تاني خالص"). Mirrors
 * Modules\Wallet\Entities\UserWallet column-for-column, keyed on
 * agency_id instead of user_id.
 *
 * Not yet wired to Agency::getSalaryAttribute() or any money flow — see
 * AgencyWalletHelper.
 */
class AgencyWallet extends Model
{
    protected $fillable = [
        'agency_id',
        'balance',
        'cut_amount',
        'pending_amount',
    ];

    public function logs()
    {
        return $this->hasMany(AgencyWalletLog::class, 'wallet_id');
    }

}
