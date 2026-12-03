<?php

namespace Modules\Profile\Social\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Follow extends Model
{
    protected $table = 'follows';

    protected $guarded = [];

    public function followed()
    {
        return $this->belongsTo(User::class, 'followed_user_id');
    }

    public function follower()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
