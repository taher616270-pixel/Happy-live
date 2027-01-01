<?php

declare(strict_types=1);

namespace Modules\Vip\Support\Privileges;

/**
 * Optional second face of a {@see PrivilegeReader}: "I am about to be asked about all of these users, fetch them at once".
 * A list of people (followers, visitors...) calls preload() once with every id it will render, so the answers cost a few
 * queries for the whole list and not a few per user. A reader that has nothing to batch (the Null one) does not implement it,
 * and the caller then simply asks one by one.
 */
interface PreloadsPrivileges
{
    /** @param list<int|string> $userIds */
    public function preload(array $userIds): void;
}
