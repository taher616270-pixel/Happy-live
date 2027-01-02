<?php

namespace Modules\Family\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Family\Database\Factories\FamilyUserFactory;

class FamilyUser extends Model
{
    use HasFactory;

    protected $table = 'family_user';

    protected $guarded = [];

    protected static function newFactory(): FamilyUserFactory
    {
        return FamilyUserFactory::new();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
