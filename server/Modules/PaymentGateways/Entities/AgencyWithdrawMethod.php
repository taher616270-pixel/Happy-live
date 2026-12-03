<?php

namespace Modules\PaymentGateways\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A way a charging agency takes its balance out, set by the admin in the agency settings (own fee, own minimum; not the withdrawal add-on's methods). */
class AgencyWithdrawMethod extends Model
{
    protected $table = 'f_payment_gateways__agency_withdraw_methods';

    protected $guarded = [];

    protected $casts = ['status' => 'boolean', 'sort' => 'integer'];

    public function fields(): HasMany
    {
        return $this->hasMany(AgencyWithdrawMethodField::class, 'method_id')->orderBy('sort')->orderBy('id');
    }
}
