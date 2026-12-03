<?php

namespace Modules\Moment\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class MomentUserGift extends Model
{

    protected $table = 'moment_user_gifts';

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function moment()
    {
        return $this->belongsTo(Moment::class, 'moment_id');
    }
}
