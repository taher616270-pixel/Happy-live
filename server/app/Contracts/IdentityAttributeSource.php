<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * A feature's piece of a user's identity that travels in the stream token (and is pushed again when it changes).
 *
 * key(): the attribute name, ^[a-z][a-z0-9_]{0,7}$. valuesFor(): ONE batched read for any number of users, user id => value; a value is a string
 * of at most 128 bytes, "0" means "this user has none". A user the source leaves out is "unknown" to the reader, which is different from "0".
 */
interface IdentityAttributeSource
{
    public function key(): string;

    /**
     * @param list<int> $userIds
     * @return array<int,string>
     */
    public function valuesFor(array $userIds): array;
}
