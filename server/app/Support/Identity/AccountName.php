<?php

declare(strict_types=1);

namespace App\Support\Identity;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * THE name a panel account (a row of admin_users: staff, a position's account, a BD, a sub-account) is shown under, in one place:
 * the name it was given, else the e-mail it signs in with. A row with neither is shown by its number by the caller (the fallback).
 */
final class AccountName
{
    /** the SQL spelling of the same rule, for a list that builds "name - id" rows in the query */
    public const SQL = "COALESCE(NULLIF(name, ''), email, '')";

    /** @param object|array<string, mixed>|null $account any row that carries `name` and `email` (a model, a joined row, an array) */
    public static function of(object|array|null $account, string $fallback = ''): string
    {
        if ($account === null) {
            return $fallback;
        }

        $get = static fn (string $key): string => trim((string) (is_array($account) ? ($account[$key] ?? '') : ($account->{$key} ?? '')));

        return $get('name') !== '' ? $get('name') : ($get('email') !== '' ? $get('email') : $fallback);
    }

    /** id => name for a select of accounts: the rows of the query, each under its AccountName */
    public static function options(EloquentBuilder $query): array
    {
        return $query->get(['id', 'name', 'email'])->mapWithKeys(fn ($account) => [$account->id => self::of($account, 'ID: ' . $account->id)])->all();
    }

    /** the accounts whose name or e-mail match the LIKE $pattern (escaped by the caller, as IdSearch::containsText does) */
    public static function matching(EloquentBuilder|QueryBuilder $query, string $pattern): EloquentBuilder|QueryBuilder
    {
        return $query->where(fn ($q) => $q->where('name', 'like', $pattern)->orWhere('email', 'like', $pattern));
    }
}
