<?php

namespace Modules\Gifts\Support;

use App\Support\UserExtensions;

/** How the gifts' columns of a user row read (DECIMAL(20,4) comes back from PDO as a string): User::$casts used to hold them; same casts. */
final class UserGiftColumns
{
    public static function register(): void
    {
        foreach (['gold'] as $column) {
            UserExtensions::cast($column, 'float', 'gifts');
        }
    }
}
