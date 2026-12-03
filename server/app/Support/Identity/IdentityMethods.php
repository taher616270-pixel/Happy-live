<?php

declare(strict_types=1);

namespace App\Support\Identity;

use App\Support\Ids;

/**
 * identity.methods: the empty place where the ways a person is named are registered. A feature that gives people a number, a handle or a
 * phone to be known by registers an IdentityMethod from its provider:
 *
 *   IdentityMethods::register(new SomeIdentity(), 'some_feature');
 *
 * and the base asks the place, never the feature:
 *
 *   IdentityMethods::displayFor([1, 2, 3]);       // [1 => 'AB12', 2 => '2', 3 => '3']  what is shown, in one batch
 *   IdentityMethods::resolve($typed);             // [5, 9]  the people a typed value names, from the ways whose shape it has
 *
 * Rules:
 *  - the base registers `user_id` (users.id) and nothing else; it is always there, so a display always has a value;
 *  - what is shown is the value of the registered way with the highest priority that has one for the person, else his id;
 *  - a key is registered once: another owner taking it is a LogicException at boot, the same owner again replaces quietly;
 *  - displayFor asks each way once for the people still without a value (a few queries for a whole list, never one per row); resolve
 *    asks only the ways whose accepts() says the typed value can be theirs;
 *  - a failing way reaches the caller (a broken feature is a 500 that gets seen, not a search that silently finds less).
 */
final class IdentityMethods
{
    /** A typed value longer than this names nobody (it is never sent to a way). */
    public const MAX_INPUT = 64;

    /** @var array<string, array{owner: string, method: IdentityMethod}> */
    private static array $methods = [];

    public static function register(IdentityMethod $method, string $owner): void
    {
        $key = $method->key();
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $key)) {
            throw new \InvalidArgumentException("not an identity method key: {$key}");
        }
        if ($key === UserIdIdentity::KEY) {
            throw new \LogicException("identity method '{$key}' is the base's own");
        }
        if (isset(self::$methods[$key]) && self::$methods[$key]['owner'] !== $owner) {
            throw new \LogicException("identity method '{$key}' is already registered by '" . self::$methods[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$methods[$key] = ['owner' => $owner, 'method' => $method];
    }

    /** @return list<IdentityMethod> every way, the highest priority first (ties by key), the base's own among them */
    public static function methods(): array
    {
        $all = array_map(fn (array $m) => $m['method'], array_values(array_filter(self::$methods, fn (array $m) => \App\Support\FeatureSwitch::ownerOn($m['owner']))));
        $all[] = new UserIdIdentity();
        usort($all, fn (IdentityMethod $a, IdentityMethod $b) => [$b->priority(), $a->key()] <=> [$a->priority(), $b->key()]);

        return $all;
    }

    /**
     * What is shown for each of these people.
     *
     * @param  iterable<mixed>  $userIds
     * @return array<int, string> user id => the shown value (every id asked has one)
     */
    public static function displayFor(iterable $userIds): array
    {
        $left = [];
        foreach ($userIds as $raw) {
            if (($id = Ids::one($raw)) !== null) {
                $left[$id] = $id;
            }
        }

        $shown = [];
        foreach (self::methods() as $method) {
            if ($left === []) {
                break;
            }
            foreach ($method->displayFor(array_values($left)) as $id => $value) {
                $value = (string) $value;
                if ($value !== '' && isset($left[(int) $id])) {
                    $shown[(int) $id] = $value;
                    unset($left[(int) $id]);
                }
            }
        }

        return $shown;
    }

    public static function display(mixed $userId): string
    {
        $id = Ids::one($userId);

        return $id === null ? '' : (self::displayFor([$id])[$id] ?? (string) $id);
    }

    /**
     * The people a typed value names, from the ways whose shape the value has.
     *
     * @return list<int>
     */
    public static function resolve(string $input): array
    {
        $input = trim($input);
        if ($input === '' || mb_strlen($input) > self::MAX_INPUT) {
            return [];
        }

        $ids = [];
        foreach (self::methods() as $method) {
            if ($method->accepts($input)) {
                foreach ($method->resolve($input) as $id) {
                    $ids[(int) $id] = (int) $id;
                }
            }
        }

        return array_values($ids);
    }

    /**
     * The people whose value CONTAINS what was typed, from the ways that answer a partial value (SearchableIdentity) and whose shape the
     * typed value has: what a search box asks. resolve() is the exact one.
     *
     * @return list<int>
     */
    public static function search(string $input): array
    {
        $input = trim($input);
        if ($input === '' || mb_strlen($input) > self::MAX_INPUT) {
            return [];
        }

        $ids = [];
        foreach (self::methods() as $method) {
            if ($method instanceof SearchableIdentity && $method->accepts($input)) {
                foreach ($method->search($input) as $id) {
                    $ids[(int) $id] = (int) $id;
                }
            }
        }

        return array_values($ids);
    }

    /**
     * identity.lookup: the people who carry any of these values, from the ways that answer many values at once (BulkIdentityLookup).
     * Without such a way the answer is empty and the caller (a contact finder) simply shows nobody.
     *
     * @param  list<string>  $typed
     * @return list<array{user_id:int,key:string}>
     */
    public static function lookup(array $typed): array
    {
        $found = [];
        foreach (self::methods() as $method) {
            if ($method instanceof BulkIdentityLookup) {
                foreach ($method->lookup($typed) as $row) {
                    $found[] = ['user_id' => (int) $row['user_id'], 'key' => (string) $row['key']];
                }
            }
        }

        return $found;
    }

    /** who registered what: for the boot report and the tests */
    public static function registered(): array
    {
        $out = [UserIdIdentity::KEY => 'base'];
        foreach (self::$methods as $key => $m) {
            $out[$key] = $m['owner'];
        }

        return $out;
    }

    /** tests only */
    public static function flush(): void
    {
        self::$methods = [];
    }
}
