<?php

declare(strict_types=1);

namespace App\Events\Users;

/**
 * PORT-EV1 (base.user_registered): a user row was created, by any path (an app signup, the panel, a console command).
 *
 * Dispatched by UserObserver::created() AFTER the transaction around the insert committed (immediately when there is none),
 * so a listener never acts on a signup that was rolled back, and it runs with no transaction of the base open. The profile
 * and settings rows the base creates with the user are already there. A listener that throws is logged and swallowed
 * (App\Support\AfterCommit): it can neither fail the signup nor starve the listeners after it.
 *
 * `source` is the identity the account was created with - the source each installed sign-in method registered (email in the base) - read from the
 * columns that were set, or null when the row had none (a panel-made user). It is a hint (an invite feature may read it),
 * never a check to trust. Not fired for a restore or an update.
 */
final class UserRegistered
{
    public function __construct(
        public readonly int $userId,
        public readonly ?string $source = null,
    ) {
    }
}
