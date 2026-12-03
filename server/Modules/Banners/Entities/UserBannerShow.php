<?php

namespace Modules\Banners\Entities;

use Illuminate\Database\Eloquent\Model;

class UserBannerShow extends Model
{
    protected $fillable = [
        'user_id',
        'banner_id',
    ];

    public function banner()
    {
        return $this->belongsTo(Banner::class);
    }
}
