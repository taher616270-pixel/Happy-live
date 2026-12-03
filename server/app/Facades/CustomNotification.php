<?php

namespace App\Facades;

use Illuminate\Support\Facades\Facade;

class CustomNotification extends Facade
{
    protected static function getFacadeAccessor()
    {
        return 'CustomNotification';
    }


}
