<?php

namespace Modules\PaymentGateways\Entities;

use Modules\PaymentGateways\Entities\Scopes\ShippingAgencyScope;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Entities\PaymentGateway;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AgentEarningWithdrawalRequest extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        // a request is a record of money held on its agency: no screen deletes it (the generic delete of the panel included, a platform admin too);
        // the hold and the row are settled together by the withdrawal that took over, not by a delete
        // it says why (the panel's delete action shows the message of the exception: "Delete failed : ..."), instead of answering "Delete succeeded" over a row that stays
        static::deleting(function (): void {
            throw new \LogicException(__('Pending requests are not deleted: they move to the new withdrawal.'));
        });
    }

    public function agent()
    {
        return $this->belongsTo(User::class, 'agency_owner_id');
    }

    public function agency()
    {
        // the host agency the request is for (type 1): the shared agency model with its shipping-agency filter swapped for the host one,
        // so a request never reaches a shipping agency
        return $this->belongsTo(ShippingAgency::class, 'agency_id')->withoutGlobalScope(ShippingAgencyScope::class)->where('agencies.type', 1);
    }

    public function payment_gateway()
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_gateway_id');
    }

    public function country()
    {
        return $this->belongsTo(\App\Support\FeatureModels::of('country'), 'country_id');
    }
}
