<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Closure;

/**
 * The ONE way a list of users is searched in the panel: the search field of the unified bar (<x-panel.find>) on the admin users, the
 * portal users and the free users. Before, each list also carried a "User" filter field with the same match under another name; that field is gone.
 *
 * What a typed text matches is decided here and nowhere else.
 */
final class UserSearch
{
    public static function placeholder(): string
    {
        return __('Search by name, email or ID');
    }

    /** the closure a Grid's quickSearch() takes: ($model, $typedText) */
    public static function quick(): Closure
    {
        return fn ($model, $input) => $model->where(fn ($query) => self::match($query, (string) $input));
    }

    public static function match($query, string $input): void
    {
        \App\Support\UserNameSearch::matches($query, $input, 'and');
        $query->orWhere('name', 'like', \App\Support\IdSearch::containsText($input))
            ->orWhere(\App\Support\Identity\UserNumber::column(), 'like', "%$input%")
            ->orWhereIn('users.id', app(\App\Contracts\DisplayId::class)->userIdsMatching($input))
            ->orWhereIn('users.id', \App\Support\Identity\IdentityMethods::resolve($input))
            ->orWhere('email', 'like', "%$input%");

        // the numeric ID the panel shows for a user is his id
        if (ctype_digit($input)) {
            $query->orWhere('users.id', (int) $input);
        }
    }
}
