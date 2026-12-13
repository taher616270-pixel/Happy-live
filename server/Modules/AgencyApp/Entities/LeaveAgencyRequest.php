<?php

namespace Modules\AgencyApp\Entities;

use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\Agent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class LeaveAgencyRequest extends Model
{

    protected $guarded = [];

    public function agency()
    {
        return $this->belongsTo(Agency::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function admin()
    {
        return $this->belongsTo(Agent::class, 'admin_id');
    }

    protected static function boot()
    {
        parent::boot();
        self::saving(function ($model) {
            if ($model->status === 1) {
                $user = User::find($model->user_id);
                app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($user, 1);
            }
        });
    }
}
