<?php

declare(strict_types=1);

namespace App\Features;

use Closure;

/**
 * What `feature:remove` asks before it detaches a feature. The base holds no list of reasons: a feature that keeps
 * state a removal must not strand registers a check here from its provider, and writes the sentence the operator
 * reads. A check returns the blockers (each one refuses the removal) and the notes (printed in the plan).
 */
final class RemovalChecks
{
    /** @var array<string, Closure> */
    private static array $checks = [];

    /** @param Closure(string $slug, array $manifest): array{blockers?:string[],notes?:string[]} $check */
    public static function register(string $owner, Closure $check): void
    {
        self::$checks[$owner] = $check;
    }

    /** @return array{blockers:string[],notes:string[]} */
    public static function run(string $slug, array $manifest): array
    {
        $blockers = [];
        $notes = [];
        foreach (self::$checks as $check) {
            $r = $check($slug, $manifest);
            array_push($blockers, ...array_values((array) ($r['blockers'] ?? [])));
            array_push($notes, ...array_values((array) ($r['notes'] ?? [])));
        }

        return ['blockers' => $blockers, 'notes' => $notes];
    }

    public static function flush(): void
    {
        self::$checks = [];
    }
}
