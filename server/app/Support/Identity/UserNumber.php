<?php

declare(strict_types=1);

namespace App\Support\Identity;

use App\Models\User;
use App\Support\IdSearch;
use App\Support\UserPayload;
use Illuminate\Database\Eloquent\Builder;

/**
 * THE number a person is shown and found by, in one place. The base knows the plain ID (users.id); a server with the public-number add-on has one
 * as well (stored in the existing users.uid column) and that one is the number: shown on every card, typed into every search.
 * Everything in the base that prints, searches or sorts by "the person's number" goes through here, so a base without the add-on shows and
 * finds by ID and a base with it shows and finds by that number, and neither side names the other.
 */
final class UserNumber
{
    /** whether the public-number add-on is on this server (it registers the part `uid`) */
    public static function hasUid(): bool
    {
        return UserPayload::has('uid');
    }

    /** the column holding the number, qualified: `users.id` or `users.uid` (SQL fragments; a fixed set, never user input) */
    public static function column(string $table = 'users'): string
    {
        return $table . '.' . (self::hasUid() ? 'uid' : 'id');
    }

    /** the select entry that brings the number as the `uid` attribute: the add-on's column, or the ID under the same name when there is none */
    public static function selectColumn(string $table = 'users'): string
    {
        return self::hasUid() ? $table . '.uid' : $table . '.id as uid';
    }

    /** the number of one person, as text: his public number when he has one and the add-on is on, else his ID */
    public static function of(?User $user): string
    {
        if ($user === null) {
            return '';
        }

        return (string) (UserPayload::value(null, 'uid', $user, null) ?? $user->getKey());
    }

    /** the person a typed number names, exactly: by ID; with the add-on by its number first, and by the small ID only when no one has that number (a number that is one person's public number and another's ID names the first) */
    public static function exact(Builder $builder, mixed $typed): Builder
    {
        $key = IdSearch::normalize($typed);
        if ($key === '') {
            return $builder->whereRaw('1 = 0');
        }
        $table = $builder->getModel()->getTable();
        if (self::hasUid()) {
            // the shown number wins: the small ID answers only while no one has that number as his uid (one query, so it composes inside any nested where)
            return $builder->where(fn (Builder $q) => $q->where($table . '.uid', $key)->when(ctype_digit($key), fn (Builder $i) => $i->orWhere(fn (Builder $id) => $id->where($table . '.id', (int) $key)
                ->whereNotExists(fn ($taken) => $taken->selectRaw('1')->from($table, 'uid_taken')->where('uid_taken.uid', $key)))));
        }

        return ctype_digit($key) ? $builder->where($table . '.id', (int) $key) : $builder->whereRaw('1 = 0');
    }

    /** the people whose number contains what was typed (a LIKE for the public number; a prefix of digits on the ID) */
    public static function containing(Builder $builder, mixed $typed): Builder
    {
        $table = $builder->getModel()->getTable();
        if (self::hasUid()) {
            $key = IdSearch::normalize($typed);

            return $builder->where(fn (Builder $q) => $q->where($table . '.uid', 'like', IdSearch::contains($typed))->when(ctype_digit($key), fn (Builder $i) => $i->orWhere($table . '.id', (int) $key)));
        }

        return $builder->where(fn (Builder $q) => self::exact($q, $typed));
    }
}
