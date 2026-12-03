<?php

declare(strict_types=1);

namespace App\Events\Users;

/** The user is online right now (raised by the last-seen job on every touch). A feature that owes the user something on arrival listens to it; the base never names it. */
final class UserSeen
{
    public function __construct(public readonly int $userId)
    {
    }
}
