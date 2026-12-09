<?php

namespace Modules\AgencyApp\Entities;

use Modules\AgencyApp\Entities\Agency;
use Modules\Profile\PersonalData\Entities\Country;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AdditionalInfo extends Model
{

    protected $guarded = [];

    public function agency()
    {
        return $this->belongsTo(Agency::class);
    }

    public function country()
    {
        return $this->belongsTo(Country::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
