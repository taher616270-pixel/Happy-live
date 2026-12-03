<?php

namespace Modules\PaymentGateways\Entities;

use Illuminate\Database\Eloquent\Model;

/** A charging agency's request to top its balance up by a transfer: the figures the agent saw, the receipt, and the admin's verdict. */
class AgencyTopupRequest extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected $table = 'f_payment_gateways__agency_topup_requests';

    protected $guarded = [];

    protected $casts = ['coins' => 'integer', 'agency_id' => 'integer', 'requester_id' => 'integer', 'decided_at' => 'datetime'];
}
