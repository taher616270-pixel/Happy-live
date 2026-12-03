<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;

/**
 * PORT (features -> base): the number a person is SHOWN and SEARCHED by. The base knows one number, `users.uid` (the permanent public ID);
 * a feature that lets a person wear another number in its place (a special ID) binds the real one from its provider. A base without
 * such a feature gets NullDisplayId: the shown number is the uid and a search finds nothing beyond it.
 */
interface DisplayId
{
    /** What is shown for this user: the worn number if a feature has one, else the user's own uid. */
    public function displayFor(User $user): string;

    /** The user a typed number belongs to when it is a worn (non-uid) number, exactly; null when it is no such number. */
    public function resolveSearch(string $query): ?int;

    /**
     * Users whose worn number matches (a search box: 'contains' | 'starts'); ids only, so the base adds `OR id IN (...)` to its own
     * uid / name search. Empty without a feature.
     *
     * @return list<int>
     */
    public function userIdsMatching(string $query, string $mode = 'contains'): array;

    /** Whether a feature sells or lets people wear this exact number, so a new person's uid must not take it. False without a feature. */
    public function isSoldNumber(string $value): bool;
}
