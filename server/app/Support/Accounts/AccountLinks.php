<?php

declare(strict_types=1);

namespace App\Support\Accounts;

/**
 * What the base asks of "linked accounts on one phone" without naming the feature that keeps them (account switching).
 * The feature binds the real one from its provider; a base without it binds NullAccountLinks: nothing is linked, so nothing is refused,
 * listed or removed.
 */
interface AccountLinks
{
    /**
     * A sign-in that asks to ADD an account (is_multi) must not name the account already signed in.
     *
     * @param  array<string,mixed>  $fields  the sign-in's fields (is_multi among them)
     *
     * @throws \Exception when the account being signed in is the current one
     */
    public function refuseCurrentAccount(int $userId, array $fields): void;

    /**
     * Admin display: the links (parent_user_id, child_user_id) held on each device token, keyed by token, and the users they name.
     * Read-only, for the panel's "other accounts on the same device" modal; never for a decision.
     *
     * @param  list<string>  $deviceTokens
     * @return array{links: array<string, list<object>>, users: array<int, object>}
     */
    public function linksOnDevices(array $deviceTokens): array;
}
