<?php

declare(strict_types=1);

namespace App\Events\Users;

/**
 * base.user_created: a user row was just inserted, by any path (an app signup, the panel, a console command, a factory).
 *
 * Dispatched synchronously from UserObserver::created(), INSIDE the transaction around the insert, before the settings row and
 * before UserRegistered: it is the place for a feature to write the row it keeps about every user (the profile feature writes the
 * profile row), so that the code that runs next in the same request finds it. A listener's exception fails the insert, like the
 * base's own rows would. Work that must not act on a signup that rolled back belongs on UserRegistered (after the commit).
 */
final class UserCreated
{
    public function __construct(
        public readonly int $userId,
    ) {
    }
}
