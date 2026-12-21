<?php

declare(strict_types=1);

namespace App\Support\Identity;

use App\Models\User;

/**
 * THE name a person is shown under, in one place. A person who has not set a name is "user #<number>" in every language (the number being the one
 * UserNumber answers), and the API and the panel both print exactly that, so the same account never reads two ways.
 */
final class UserName
{
    /** the name as typed, or the fallback when there is none */
    public static function of(?User $user): string
    {
        if ($user === null) {
            return '';
        }

        return self::orFallback($user->name, UserNumber::of($user));
    }

    /** for a row that carries a name and a number but is not a User model (a joined row, a resource's attributes) */
    public static function orFallback(mixed $name, mixed $number): string
    {
        $name = is_string($name) ? trim($name) : '';

        // English in every language, on purpose (an owner decision): the label is an identifier more than a word
        return $name !== '' ? $name : 'user #' . $number;
    }
}
