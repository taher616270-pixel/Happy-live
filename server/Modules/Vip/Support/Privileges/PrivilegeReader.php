<?php

declare(strict_types=1);

namespace Modules\Vip\Support\Privileges;

use App\Models\User;

/**
 * "Does this user hold privilege behaviour <type>?" (hide online time, hide visits, custom frames...), asked by base
 * screens and resources without knowing which feature grants it (PORTS-backlog, Mokalled's request; replaces the base's
 * direct use of the VIP PrivilegeGate).
 *
 * The VIP/store features bind the real reader from their provider; a base without them binds NullPrivilegeReader and
 * nobody holds anything. A privilege is a permission, not money: it never moves a balance. `$type` is the numeric
 * behaviour type (the value of the store's WareType).
 *
 * A string user is an id written as text ('7'); a non-numeric one ('abc'), zero, a negative id or null is nobody: false.
 * Absence is always false (fail closed): a reader that cannot tell never grants.
 */
interface PrivilegeReader
{
    public function has(User|int|string|null $user, int $type): bool;

    /** the fixed colour the VIP level gives this behaviour (the coloured name, type 18), '' when he does not hold it, has switched it off, or the level gives none */
    public function color(User|int|string|null $user, int $type): string;
}
