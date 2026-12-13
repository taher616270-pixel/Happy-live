<?php

namespace Modules\AgencyApp\Entities;

use App\Models\User;

use Modules\AgencyApp\Entities\AgencyWallet;

use Illuminate\Database\Eloquent\Model;

/**
 * Ledger row for AgencyWallet. Mirrors Modules\Wallet\Entities\WalletLog
 * column-for-column, keyed on agency_id instead of user_id, plus
 * source_user_id: which host's target achievement this commission credit
 * came from (null for payouts/reservations, which spend the pooled balance
 * rather than crediting from one host) — see the 2026_08_31_220000 migration.
 */
class AgencyWalletLog extends Model
{
    /**
     * The same contract as Modules\Wallet\Entities\WalletLog (#565, #637): amount == after_amount - before_amount in
     * AVAILABLE money, and a row is never updated. It is the third layer under the row lock and the check made under it:
     * a payout that raced past both is refused here, instead of printing money.
     */
    use \Modules\Wallet\Concerns\EnforcesLedgerContract;

    protected $fillable = [
        'wallet_id',
        'agency_id',
        'amount',
        'operation',
        'type',
        'before_amount',
        'after_amount',
        'related_id',
        'source_user_id',
        'operation_key',
    ];

    public function wallet()
    {
        return $this->belongsTo(AgencyWallet::class, 'wallet_id');
    }

    public function sourceUser()
    {
        return $this->belongsTo(User::class, 'source_user_id');
    }

    public function relatedUser()
    {
        return $this->belongsTo(User::class, 'related_id');
    }

}
