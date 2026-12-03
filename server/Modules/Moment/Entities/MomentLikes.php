<?php

namespace Modules\Moment\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class MomentLikes extends Model
{

    protected $fillable = ['user_id', 'moment_id'];

    protected $table = 'moment_user_likes';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::created(fn (self $row) => \Modules\Moment\Services\MomentScores::keep((int) $row->moment_id, ['likes_n' => 1]));
        static::deleted(fn (self $row) => \Modules\Moment\Services\MomentScores::keep((int) $row->moment_id, ['likes_n' => -1]));
    }

    public function user()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }

    public function moment()
    {
        return $this->hasOne(Moment::class, 'id', 'moment_id');
    }
}
