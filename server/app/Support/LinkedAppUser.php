<?php

namespace App\Support;

use App\Models\User;

/**
 * The app user a panel account's admin_users.app_id links to - when the link is real. app_id is a string column with a UNIQUE index, and MySQL
 * reads '0971911' / '971911.0' / '+971911' as the number 971911 while the index sees three other strings: a row whose app_id is such an
 * alias (made before the form refused them) would otherwise reach the real holder, in another tree, through every User::find($app_id)
 * that sets or clears a flag on the linked user. Only a canonical id names a linked user; anything else names nobody.
 */
final class LinkedAppUser
{
    public static function of(mixed $appId): ?User
    {
        $id = Ids::one($appId);

        if ($id === null || (string) $id !== (string) $appId) {
            return null;
        }

        return User::find($id);
    }
}
