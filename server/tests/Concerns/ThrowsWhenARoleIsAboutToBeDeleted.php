<?php

namespace Tests\Concerns;

use App\Events\Admin\AdminRoleDeleting;
use Illuminate\Support\Facades\Event;

/**
 * A listener on AdminRoleDeleting that throws, written HERE and not in a module's test file on purpose: the event dispatcher
 * (FeatureAwareDispatcher) skips a listener written inside a module's file while that feature reads as off, and a test that
 * mocks Cache makes every feature switch read as off. A closure from this file is the base's own and always runs.
 */
trait ThrowsWhenARoleIsAboutToBeDeleted
{
    protected function throwWhenRoleIsDeleting(int $roleId, string $message): void
    {
        Event::listen(AdminRoleDeleting::class, function (AdminRoleDeleting $e) use ($roleId, $message) {
            if ($e->roleId === $roleId) {
                throw new \RuntimeException($message);
            }
        });
    }
}
