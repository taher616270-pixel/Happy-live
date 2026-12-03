<?php

declare(strict_types=1);

namespace App\Support\Identity;

use App\Support\Ids;

/** The one way the base knows: the person's own small id. Always has a value, so the display never comes back empty. */
final class UserIdIdentity implements IdentityMethod
{
    public const KEY = 'user_id';

    public function key(): string
    {
        return self::KEY;
    }

    public function priority(): int
    {
        return 0;
    }

    public function accepts(string $input): bool
    {
        return Ids::one($input) !== null;
    }

    public function displayFor(array $userIds): array
    {
        $out = [];
        foreach ($userIds as $id) {
            $out[(int) $id] = (string) (int) $id;
        }

        return $out;
    }

    /** The id names a person by being the id; a search adds it to a whereIn, which finds nobody when no such user exists. */
    public function resolve(string $value): array
    {
        $id = Ids::one($value);

        return $id === null ? [] : [$id];
    }
}
