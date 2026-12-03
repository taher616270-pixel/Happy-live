<?php

namespace Modules\Banners\Entities;

use Illuminate\Database\Eloquent\Model;

/** A row of banner_country: a country a banner is shown in. The country itself is the profile feature's; only its id is kept here. */
class BannerCountry extends Model
{
    protected $table = 'banner_country';

    protected $fillable = ['home_carousel_id', 'country_id'];
}
