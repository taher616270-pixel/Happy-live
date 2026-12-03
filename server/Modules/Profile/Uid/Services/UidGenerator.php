<?php

declare(strict_types=1);

namespace Modules\Profile\Uid\Services;

use App\Models\User;
use App\Support\UserPayload;

/**
 * Draws the UID of a new account. Always server-generated (never a client-supplied one): the UID is a public number, and letting callers
 * choose it would allow squatting on sellable special numbers.
 */
final class UidGenerator
{
    /** a free 7-digit number, or an 8-digit one when the short range is too dense */
    public static function draw(): string
    {
        return self::generate()
            ?? self::generate(10000000, 99999999)
            ?? throw new \RuntimeException('unable to allocate a unique UID');
    }

    /**
     * Draw a random numeric UID that is free in BOTH users.uid (incl. trashed rows - the unique index covers them) and the numbers a
     * feature sold or lists for sale (the public_id_reserved part), so a new person never receives a number that was sold. Returns null
     * when the range is too dense; the caller then widens the range. The users.uid unique index is the final arbiter for the race
     * between check and insert (the repository retries once on 1062).
     */
    public static function generate(int $min = 1000000, int $max = 9999999, int $attempts = 25): ?string
    {
        for ($i = 0; $i < $attempts; $i++) {
            $uid = (string) random_int($min, $max);

            // never a number that is already someone's ID: typed into a search it would name two people
            $taken = User::withTrashed()->where('uid', $uid)->exists()
                || User::withTrashed()->whereKey((int) $uid)->exists()
                || UserPayload::value(null, 'public_id_reserved', $uid, false);

            if (! $taken) {
                return $uid;
            }
        }

        return null;
    }
}
