<?php

declare(strict_types=1);

namespace App\Support\Identity;

/**
 * One way a person is NAMED to other people (identity.methods): a number, a handle, a phone... The base knows one way, the small id
 * (`users.id`); a feature adds its own by registering one of these in IdentityMethods. The base never names a feature's way.
 */
interface IdentityMethod
{
    /** Lower-case name of the way, unique among the registered ways. */
    public function key(): string;

    /** The way with the highest priority that has a value for a person is the one shown. The base's own way is 0. */
    public function priority(): int;

    /**
     * Whether a typed value can be of this way, judged from its SHAPE only (no query): a search never runs a LIKE on every way, only
     * on the ones whose shape the input has.
     */
    public function accepts(string $input): bool;

    /**
     * What is shown for these people, ONE query for the whole list (never one per person).
     *
     * @param  list<int>  $userIds
     * @return array<int, string> user id => the value, only for the people who have one
     */
    public function displayFor(array $userIds): array;

    /**
     * The people who carry exactly this value.
     *
     * @return list<int>
     */
    public function resolve(string $value): array;
}
