<?php

declare(strict_types=1);

namespace App\Events\Users;

/**
 * UD-1 (base.user_deleted, first half): a user is about to be deleted - soft (deleted_at) or hard (the row goes).
 *
 * Dispatched synchronously from UserObserver::deleting / forceDeleting, inside the delete, BEFORE anything is removed:
 * the moment a feature can still read its own rows about this user (who followed whom, which groups he sat in) and
 * clean them, without the base importing the feature. Work that must not run if the delete rolls back belongs on
 * UserDeleted (after the commit).
 */
final class UserDeleting
{
    public function __construct(
        public readonly int $userId,
        public readonly bool $hard,
    ) {
    }
}
