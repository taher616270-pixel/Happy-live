<?php

declare(strict_types=1);

namespace App\Events\Admin;

/**
 * A dashboard account (admin_users row) is about to be deleted from the panel's Delete button.
 *
 * Dispatched synchronously from the delete action, BEFORE the row goes: a feature that holds rows about the account
 *  still reads them and cleans them, without the base naming the
 * feature. A listener that throws stops the delete, as the inline cleanup it replaces did.
 */
final class AdminUserDeleting
{
    /** @param list<array{id: int, slug: string}> $roles the roles the account holds at this moment */
    public function __construct(
        public readonly int $adminUserId,
        public readonly array $roles,
    ) {
    }
}
