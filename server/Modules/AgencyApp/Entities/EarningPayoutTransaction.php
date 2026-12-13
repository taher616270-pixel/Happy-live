<?php

namespace Modules\AgencyApp\Entities;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;

class EarningPayoutTransaction extends Model
{

    protected $table = 'earning_payout_transactions';

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class, 'oid');
    }

    public function agency()
    {
        return $this->belongsTo(Agency::class, 'oid');
    }
}
