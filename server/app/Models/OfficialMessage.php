<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OfficialMessage extends Model
{
    protected $table = 'official_messages';

    protected $guarded = [];

    protected $casts = ['data' => 'array'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** what the users did with this message: a row per user who read / opened it */
    public function reads()
    {
        return $this->hasMany(OfficialMessageRead::class);
    }
}
