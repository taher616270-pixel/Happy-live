<?php

namespace Modules\Events\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WinnerReward extends Model
{
    use HasFactory;

    public function reward()
    {
        return $this->belongsTo(Reward::class);
    }

    public function winnerRow()
    {
        return $this->belongsTo(Winner::class, 'winner_id');
    }

    public function winner()
    {
        return $this->hasOneThrough(User::class, Winner::class, 'id', 'id', 'winner_id', 'user_id');
    }
}
