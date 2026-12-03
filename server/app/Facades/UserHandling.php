<?php

namespace App\Facades;

use App\Models\User;
use Illuminate\Support\Facades\Facade;

/**
 * @method static hasReasonOfBan(User|string|null $who, \Illuminate\Http\Request $request)
 * @method static haveBan(User|string $who, \Illuminate\Http\Request $request)
 */
class UserHandling extends Facade
{
    protected static function getFacadeAccessor()
    {
        return 'UserHandling';
    }


}
