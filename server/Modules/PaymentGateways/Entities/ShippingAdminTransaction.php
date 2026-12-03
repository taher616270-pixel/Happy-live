<?php

namespace Modules\PaymentGateways\Entities;

use Illuminate\Database\Eloquent\Model;

/**
 * Immutable coin ledger of the country -> charge agency sale. Written only by
 * Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine inside a DB::transaction. Two rows
 * per money move (an out leg and an in leg) share a single operation_key; the
 * unique (operation_key, type, sender_id) index enforces idempotency.
 *
 * The table name and the FUND_* / CHARGE_* types are history: they were written by the position that stood between country and agency
 * (the shipping super admin, cancelled by the owner 2026-11-05). Nothing writes them any more, the rows stay and are still shown.
 */
class ShippingAdminTransaction extends Model
{
    protected $table = 'shipping_admin_transactions';

    protected $guarded = [];

    protected $casts = [
        'coins'         => 'integer',
        'before_amount' => 'integer',
        'after_amount'  => 'integer',
        'created_at'    => 'datetime',
    ];

    // Leg types written today: a country sells coins to a charge agency (operation 'sale').
    public const SALE_OUT = 'shipping_sale_out';
    public const SALE_IN  = 'shipping_sale_in';

    // Leg types of the old position (operations 'fund' and 'charge'): read-only history.
    public const FUND_OUT   = 'shipping_fund_out';
    public const FUND_IN    = 'shipping_fund_in';
    public const CHARGE_OUT = 'shipping_charge_out';
    public const CHARGE_IN  = 'shipping_charge_in';
}
