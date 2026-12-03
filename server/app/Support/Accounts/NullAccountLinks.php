<?php

declare(strict_types=1);

namespace App\Support\Accounts;

/** a base without account switching: no account is linked to another */
final class NullAccountLinks implements AccountLinks
{
    public function refuseCurrentAccount(int $userId, array $fields): void
    {
    }

    public function linksOnDevices(array $deviceTokens): array
    {
        return ['links' => [], 'users' => []];
    }
}
