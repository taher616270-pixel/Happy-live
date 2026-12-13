<?php

namespace Modules\AgencyApp\Entities;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;

class AgencyJoinRequest extends Model
{

    protected $table = 'agency_join_requests';

    protected $guarded = [];

    public function admin()
    {
        return $this->hasOne(Agent::class, 'id', 'change_status_admin_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function agency()
    {
        return $this->belongsTo(Agency::class);
    }

    protected static function booted()
    {
        self::saved(function ($model) {
            if ($model->agency_id) {
                clearAgencyCache($model->agency_id);
            }
        });

        self::deleted(function ($model) {
            if ($model->agency_id) {
                clearAgencyCache($model->agency_id);
            }
        });
    }
}
