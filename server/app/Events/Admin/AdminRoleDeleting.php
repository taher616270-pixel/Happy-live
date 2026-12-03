<?php

declare(strict_types=1);

namespace App\Events\Admin;

/**
 * A role is about to be deleted from the panel's Delete button. Dispatched synchronously, BEFORE the row goes, so the
 * features that granted something through the role (rewards) can still find its holders and take it back.
 */
final class AdminRoleDeleting
{
    public function __construct(
        public readonly int $roleId,
        public readonly string $slug,
    ) {
    }
}
