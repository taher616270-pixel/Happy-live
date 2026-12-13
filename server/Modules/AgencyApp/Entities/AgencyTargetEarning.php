<?php

namespace Modules\AgencyApp\Entities;

use Illuminate\Database\Eloquent\Model;

class AgencyTargetEarning extends Model
{

    protected $table = 'agency_target_earnings';

    protected $guarded = [];

    public function getTotalSalaryAttribute()
    {
        return floor($this->earning_usd - $this->cut_amount);
    }

    public function agency()
    {
        return $this->belongsTo(Agency::class,'agency_id');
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
