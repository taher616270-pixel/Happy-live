<?php

declare(strict_types=1);

namespace App\Events\Users;

/**
 * UD-1 (base.user_deleted): a user was deleted - soft (deleted_at set; the row and the feature rows about him are still
 * there) or hard (the row is gone). Dispatched AFTER the transaction that deleted him committed, so a listener never
 * acts on a delete that was rolled back.
 *
 * Features listen instead of the base deleting their rows (relations, lists, owned items...): the base never
 * names them. A listener that needs the rows a hard delete removes reads them on UserDeleting.
 */
final class UserDeleted
{
    public function __construct(
        public readonly int $userId,
        public readonly bool $hard,
    ) {
    }
}
