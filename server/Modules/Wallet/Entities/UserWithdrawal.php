<?php
namespace Modules\Wallet\Entities;

use Illuminate\Database\Eloquent\Model;

class UserWithdrawal extends Model
{
    protected $fillable = [
        'user_id',
        'agency_id',
        'bd_id',
        'amount',
        'payment_withdraw_type_id',
        'status',
        'meta'
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class);
    }

    /**
     * `agency` (agency_id) and `bd` (bd_id) are relations of the agencies feature, added from its provider with
     * UserWithdrawal::resolveRelationUsing: a base without it has neither source of withdrawal.
     *
     * bd is set only on a BD's own withdrawal. A BD is an `admin_users` row, so these requests carry
     * user_id = NULL and that relation — not user() — is what names the requester.
     */
}
