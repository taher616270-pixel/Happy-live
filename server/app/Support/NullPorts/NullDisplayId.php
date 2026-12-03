<?php

declare(strict_types=1);

namespace App\Support\NullPorts;

use App\Contracts\DisplayId;
use App\Models\User;

/** Without a feature that lets people wear another number, the number shown is the uid and nobody is found by any other. */
final class NullDisplayId implements DisplayId
{
    public function displayFor(User $user): string
    {
        return \App\Support\Identity\UserNumber::of($user);
    }

    public function resolveSearch(string $query): ?int
    {
        return null;
    }

    public function userIdsMatching(string $query, string $mode = 'contains'): array
    {
        return [];
    }

    public function isSoldNumber(string $value): bool
    {
        return false;
    }
}
