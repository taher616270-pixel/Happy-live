<?php

namespace Modules\GamesUtd\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PercentageGame extends Model
{
    use HasFactory;
    protected $guarded = [];

    public function users()
    {
        return $this->belongsToMany(
            User::class,
            'percentage_game_users',
            'percentage_game_id',
            'user_id'
        );
    }
    
}
